<?php

namespace App\Actions\Vouchers;

use App\Models\AppSetting;
use App\Models\AuditEvent;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherRevision;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class PrintVouchersAction
{
    public function __construct(private RecordVoucherPrintAction $recordPrint) {}

    /**
     * @param  list<int>  $voucherIds
     * @return array{path: string, revisions: Collection<int, VoucherRevision>}
     */
    public function handle(User $actor, array $voucherIds): array
    {
        $path = null;

        try {
            return DB::transaction(function () use ($actor, $voucherIds, &$path): array {
                $vouchers = Voucher::query()
                    ->whereIn('id', $voucherIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->with('items')
                    ->get();

                abort_if($vouchers->count() !== count($voucherIds), 404);
                abort_if(
                    $vouchers->contains(fn (Voucher $voucher): bool => ! in_array($voucher->status, ['draft', 'reprint_required', 'printed'], true)),
                    409,
                    'Only active vouchers can be printed.',
                );

                $voucherStatuses = $vouchers->pluck('status', 'id');
                $printedRevisions = VoucherRevision::query()
                    ->whereIn('voucher_id', $vouchers->where('status', 'printed')->modelKeys())
                    ->whereNotNull('printed_at')
                    ->whereNull('superseded_at')
                    ->orderByDesc('revision_number')
                    ->lockForUpdate()
                    ->get()
                    ->unique('voucher_id')
                    ->keyBy('voucher_id');
                $revisions = $vouchers->map(function (Voucher $voucher) use ($actor, $printedRevisions): VoucherRevision {
                    if ($voucher->status !== 'printed') {
                        return $this->recordPrint->handle($actor, $voucher);
                    }

                    $revision = $printedRevisions->get($voucher->id);
                    abort_if($revision === null, 409, 'A current printed revision is required before reprinting.');

                    return $revision;
                });
                $settings = array_replace(
                    AppSetting::printTemplateDefaults(),
                    AppSetting::query()->where('key', AppSetting::PRINT_TEMPLATE_KEY)->first()?->value ?? [],
                );
                $documents = $revisions->map(fn (VoucherRevision $revision): array => $this->document($revision->snapshot));
                $pdf = Pdf::loadView('vouchers.print', [
                    'sheets' => $this->sheets($documents->all()),
                    'settings' => $settings,
                ])->setPaper('letter', 'portrait')->output();

                $path = 'vouchers/prints/'.Str::uuid().'.pdf';
                if (! Storage::disk('local')->put($path, $pdf)) {
                    throw new RuntimeException('The voucher PDF could not be stored.');
                }

                $revisions->each(function (VoucherRevision $revision) use ($actor, $path, $voucherStatuses): void {
                    if ($voucherStatuses->get($revision->voucher_id) === 'printed') {
                        AuditEvent::create([
                            'actor_id' => $actor->id,
                            'action' => 'voucher.reprinted',
                            'auditable_type' => Voucher::class,
                            'auditable_id' => $revision->voucher_id,
                            'metadata' => [
                                'revision_number' => $revision->revision_number,
                                'pdf_path' => $path,
                            ],
                        ]);

                        return;
                    }

                    $revision->update(['generated_pdf_path' => $path]);
                });

                return [
                    'path' => $path,
                    'revisions' => $revisions,
                ];
            }, attempts: 1);
        } catch (Throwable $exception) {
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function document(array $snapshot): array
    {
        $snapshot['voucher_date_label'] = date('F j, Y', strtotime($snapshot['voucher_date']));
        $snapshot['project_scope_label'] = collect([
            $snapshot['project_name_snapshot'],
            $snapshot['scope_of_work'],
        ])->filter(fn (?string $value): bool => trim((string) $value) !== '')
            ->implode(' - ');
        $snapshot['total_label'] = $this->formatAmount((string) $snapshot['total_amount']);
        $snapshot['items'] = array_map(function (array $item): array {
            $item['amount_label'] = $item['line_type'] === 'heading'
                ? ''
                : $this->formatAmount((string) $item['amount']);

            return $item;
        }, $snapshot['items']);

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function fitsHalfSheet(array $document): bool
    {
        $lines = 10;
        $particularRowLines = [];

        foreach (['payee', 'project_scope_label'] as $field) {
            $lines += max(1, (int) ceil(mb_strlen((string) $document[$field]) / 68));
        }

        foreach ($document['items'] as $item) {
            $rowLines = 0;

            foreach (preg_split('/\R/u', (string) $item['description']) ?: [''] as $line) {
                $rowLines += max(1, (int) ceil(mb_strlen($line) / 92));
            }

            $particularRowLines[] = $rowLines;
            $lines += $rowLines;
        }

        foreach ($document['remarks'] ?? [] as $remark) {
            $rowLines = 0;

            foreach (preg_split('/\R/u', (string) $remark['text']) ?: [''] as $line) {
                $rowLines += max(1, (int) ceil(mb_strlen($line) / 92));
            }

            $particularRowLines[] = $rowLines;
            $lines += $rowLines;
        }

        $particularRowHeight = (110 / max(count($particularRowLines), 1)) - 2;
        $maximumLinesPerRow = (int) floor($particularRowHeight / 11.5);

        foreach ($particularRowLines as $rowLines) {
            if ($rowLines > $maximumLinesPerRow) {
                return false;
            }
        }

        return $lines <= 20;
    }

    /**
     * @param  list<array<string, mixed>>  $documents
     * @return list<array{type: string, documents: list<array<string, mixed>>}>
     */
    private function sheets(array $documents): array
    {
        $sheets = [];
        $halfSheetDocuments = [];

        foreach ($documents as $document) {
            if ($this->fitsHalfSheet($document)) {
                $halfSheetDocuments[] = $document;

                if (count($halfSheetDocuments) === 2) {
                    $sheets[] = ['type' => 'half', 'documents' => $halfSheetDocuments];
                    $halfSheetDocuments = [];
                }

                continue;
            }

            if ($halfSheetDocuments !== []) {
                $sheets[] = ['type' => 'half', 'documents' => $halfSheetDocuments];
                $halfSheetDocuments = [];
            }

            $sheets[] = ['type' => 'full', 'documents' => [$document]];
        }

        if ($halfSheetDocuments !== []) {
            $sheets[] = ['type' => 'half', 'documents' => $halfSheetDocuments];
        }

        return $sheets;
    }

    private function formatAmount(string $amount): string
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '00');
        $negative = str_starts_with($whole, '-');
        $whole = ltrim($whole, '-');
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole) ?? $whole;

        return ($negative ? '-' : '').$whole.'.'.str_pad(substr($fraction, 0, 2), 2, '0');
    }
}
