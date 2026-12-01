<?php

namespace App\Actions\Vouchers;

use App\Events\VoucherChanged;
use App\Models\AuditEvent;
use App\Models\Project;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherItem;
use App\Models\VoucherRemark;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateVoucherAction
{
    public function __construct(
        private CalculateVoucherTotal $calculateVoucherTotal,
        private BuildVoucherRevisionSnapshotAction $buildSnapshot,
        private SyncVoucherRemarksAction $syncVoucherRemarks,
    ) {}

    /**
     * @param  array{
     *     voucher_date: string,
     *     payee: string,
     *     project_id: int,
     *     scope_of_work?: ?string,
     *     expense_category?: ?string,
     *     prepared_by?: string,
     *     recommended_by?: ?string,
     *     noted_by?: ?string,
     *     checked_by?: ?string,
     *     approved_by?: ?string,
     *     received_by?: ?string,
     *     items: array<int, array{description: string, amount?: ?string, line_type: 'expense'|'deduction'|'heading'}>,
     *     remarks?: array<int, array{id?: int|string|null, text: string, color: 'black'|'red'}>,
     *     record_version: int|string,
     *     reason?: string
     * }  $data
     */
    public function handle(User $actor, Voucher $voucher, array $data): Voucher
    {
        return DB::transaction(function () use ($actor, $voucher, $data): Voucher {
            $voucher = Voucher::query()
                ->whereKey($voucher->id)
                ->lockForUpdate()
                ->with(['items', 'remarks'])
                ->firstOrFail();

            abort_if(
                $voucher->record_version !== (int) $data['record_version'],
                409,
                'This voucher has changed. Reload it before editing.',
            );
            $previousStatus = $voucher->status;
            $isPostPrintEdit = in_array($previousStatus, ['printed', 'reprint_required'], true);

            abort_if($previousStatus === 'cancelled', 409, 'Cancelled vouchers cannot be edited.');
            abort_unless($previousStatus === 'draft' || $isPostPrintEdit, 409, 'This voucher cannot be edited.');
            abort_if(
                $isPostPrintEdit && trim($data['reason'] ?? '') === '',
                409,
                'A reason is required for post-print edits.',
            );

            $before = $this->auditData($voucher);
            $project = Project::query()
                ->whereKey($data['project_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $isExistingProject = (int) $project->id === (int) $voucher->project_id;

            if ($project->merged_into_id !== null && ! $isExistingProject) {
                throw ValidationException::withMessages([
                    'project_id' => 'Select an active project.',
                ]);
            }

            $projectNameSnapshot = $isExistingProject
                ? $voucher->project_name_snapshot
                : $project->name;

            $voucher->update([
                'voucher_date' => $data['voucher_date'],
                'payee' => $data['payee'],
                'project_id' => $project->id,
                'project_name_snapshot' => $projectNameSnapshot,
                'scope_of_work' => $data['scope_of_work'] ?? null,
                'expense_category' => array_key_exists('expense_category', $data)
                    ? $data['expense_category']
                    : $voucher->expense_category,
                'prepared_by' => $data['prepared_by'] ?? $voucher->prepared_by,
                'recommended_by' => array_key_exists('recommended_by', $data)
                    ? $data['recommended_by']
                    : $voucher->recommended_by,
                'noted_by' => array_key_exists('noted_by', $data)
                    ? $data['noted_by']
                    : $voucher->noted_by,
                'checked_by' => array_key_exists('checked_by', $data)
                    ? $data['checked_by']
                    : $voucher->checked_by,
                'approved_by' => array_key_exists('approved_by', $data)
                    ? $data['approved_by']
                    : $voucher->approved_by,
                'received_by' => array_key_exists('received_by', $data)
                    ? $data['received_by']
                    : $voucher->received_by,
                'total_amount' => $this->calculateVoucherTotal->handle($data['items']),
                'status' => $isPostPrintEdit ? 'reprint_required' : $previousStatus,
            ]);

            VoucherItem::query()->whereBelongsTo($voucher)->delete();
            $voucher->items()->createMany($this->itemRecords($data['items']));
            $voucher->load('items');

            if (array_key_exists('remarks', $data)) {
                $this->syncVoucherRemarks->handle($voucher, $actor, $data['remarks']);
                $voucher->unsetRelation('remarks')->load('remarks');
            }

            if ($isPostPrintEdit) {
                $snapshot = $this->buildSnapshot->handle($voucher);
                $reason = $data['reason'];

                if ($previousStatus === 'printed') {
                    $voucher->revisions()->create([
                        'revision_number' => (int) $voucher->revisions()->max('revision_number') + 1,
                        'snapshot' => $snapshot,
                        'reason' => $reason,
                        'actor_id' => $actor->id,
                    ]);
                } else {
                    $pendingRevision = $voucher->revisions()
                        ->whereNull('printed_at')
                        ->whereNull('superseded_at')
                        ->orderByDesc('revision_number')
                        ->lockForUpdate()
                        ->first();

                    abort_if($pendingRevision === null, 409, 'A pending revision is required before editing.');
                    $pendingRevision->update([
                        'snapshot' => $snapshot,
                        'reason' => $reason,
                        'actor_id' => $actor->id,
                    ]);
                }
            }

            $voucher->increment('record_version');

            $metadata = [
                'before' => $before,
                'after' => $this->auditData($voucher),
            ];

            if ($isPostPrintEdit) {
                $metadata['reason'] = $data['reason'];
            }

            AuditEvent::create([
                'actor_id' => $actor->id,
                'action' => 'voucher.updated',
                'auditable_type' => Voucher::class,
                'auditable_id' => $voucher->id,
                'metadata' => $metadata,
            ]);

            event(new VoucherChanged(
                (int) $voucher->id,
                (int) $voucher->record_version,
                'updated',
            ));

            return $voucher;
        }, attempts: 5);
    }

    /**
     * @param  array<int, array{description: string, amount?: ?string, line_type: 'expense'|'deduction'|'heading'}>  $items
     * @return array<int, array{description: string, amount: ?string, line_type: 'expense'|'deduction'|'heading', sort_order: int}>
     */
    private function itemRecords(array $items): array
    {
        $records = [];

        foreach (array_values($items) as $sortOrder => $item) {
            $records[] = [
                'description' => $item['description'],
                'amount' => $item['line_type'] === 'heading' ? null : ($item['amount'] ?? null),
                'line_type' => $item['line_type'],
                'sort_order' => $sortOrder,
            ];
        }

        return $records;
    }

    /**
     * @return array<string, mixed>
     */
    private function auditData(Voucher $voucher): array
    {
        return [
            'voucher_number' => $voucher->voucher_number,
            'voucher_date' => $voucher->voucher_date->toDateString(),
            'payee' => $voucher->payee,
            'project_id' => $voucher->project_id,
            'project_name_snapshot' => $voucher->project_name_snapshot,
            'scope_of_work' => $voucher->scope_of_work,
            'expense_category' => $voucher->expense_category,
            'payment_type' => $voucher->payment_type,
            'created_by' => $voucher->created_by,
            'prepared_by' => $voucher->prepared_by,
            'recommended_by' => $voucher->recommended_by,
            'noted_by' => $voucher->noted_by,
            'checked_by' => $voucher->checked_by,
            'approved_by' => $voucher->approved_by,
            'received_by' => $voucher->received_by,
            'total_amount' => $voucher->total_amount,
            'record_version' => $voucher->record_version,
            'status' => $voucher->status,
            'items' => $voucher->items->map(fn (VoucherItem $item): array => [
                'description' => $item->description,
                'amount' => $item->amount,
                'line_type' => $item->line_type,
                'sort_order' => $item->sort_order,
            ])->all(),
            'remarks' => $voucher->remarks->map(fn (VoucherRemark $remark): array => [
                'text' => $remark->text,
                'color' => $remark->color,
                'sort_order' => $remark->sort_order,
                'created_by' => (int) $remark->created_by,
                'created_at' => $remark->created_at->toISOString(),
            ])->all(),
        ];
    }
}
