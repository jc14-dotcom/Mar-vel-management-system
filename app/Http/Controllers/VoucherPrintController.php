<?php

namespace App\Http\Controllers;

use App\Actions\Vouchers\PrintVouchersAction;
use App\Events\VoucherChanged;
use App\Http\Requests\StoreVoucherPrintRequest;
use App\Models\Voucher;
use App\Models\VoucherRevision;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class VoucherPrintController extends Controller
{
    public function store(StoreVoucherPrintRequest $request, PrintVouchersAction $print): BinaryFileResponse
    {
        $result = $print->handle($request->user(), $request->validated()['voucher_ids']);

        Voucher::query()
            ->whereIn('id', $request->validated()['voucher_ids'])
            ->get(['id', 'record_version'])
            ->each(fn (Voucher $voucher) => VoucherChanged::dispatch(
                $voucher->id,
                $voucher->record_version,
                'printed',
            ));

        return response()->file(Storage::disk('local')->path($result['path']), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="voucher-print.pdf"',
        ]);
    }

    public function show(Voucher $voucher, VoucherRevision $revision): BinaryFileResponse
    {
        return response()->file($this->revisionPath($voucher, $revision), [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function download(Voucher $voucher, VoucherRevision $revision): BinaryFileResponse
    {
        return response()->download(
            $this->revisionPath($voucher, $revision),
            sprintf('voucher-%s-revision-%02d.pdf', $voucher->voucher_number, $revision->revision_number),
            ['Content-Type' => 'application/pdf'],
        );
    }

    private function revisionPath(Voucher $voucher, VoucherRevision $revision): string
    {
        abort_unless($revision->voucher_id === $voucher->id, 404);
        abort_unless($revision->generated_pdf_path !== null, 404);

        $storage = Storage::disk('local');
        abort_unless($storage->exists($revision->generated_pdf_path), 404);

        return $storage->path($revision->generated_pdf_path);
    }
}
