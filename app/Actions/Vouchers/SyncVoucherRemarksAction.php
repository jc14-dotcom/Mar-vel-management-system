<?php

namespace App\Actions\Vouchers;

use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherRemark;
use Illuminate\Validation\ValidationException;

class SyncVoucherRemarksAction
{
    /**
     * @param  array<int, array{id?: int|string|null, text: string, color: 'black'|'red'}>  $remarks
     */
    public function handle(Voucher $voucher, User $actor, array $remarks): void
    {
        $existingRemarks = $voucher->remarks()->get()->keyBy('id');
        $retainedIds = [];

        foreach (array_values($remarks) as $sortOrder => $remarkData) {
            $remarkId = $remarkData['id'] ?? null;

            if ($remarkId !== null) {
                $remark = $existingRemarks->get($remarkId);

                if (! $remark instanceof VoucherRemark) {
                    throw ValidationException::withMessages([
                        "remarks.{$sortOrder}.id" => 'The selected remark does not belong to this voucher.',
                    ]);
                }

                $remark->update([
                    'text' => $remarkData['text'],
                    'color' => $remarkData['color'],
                    'sort_order' => $sortOrder,
                ]);
            } else {
                $remark = $voucher->remarks()->create([
                    'text' => $remarkData['text'],
                    'color' => $remarkData['color'],
                    'sort_order' => $sortOrder,
                    'created_by' => $actor->id,
                ]);
            }

            $retainedIds[] = (int) $remark->id;
        }

        if ($retainedIds === []) {
            $voucher->remarks()->delete();

            return;
        }

        $voucher->remarks()->whereNotIn('id', $retainedIds)->delete();
    }
}
