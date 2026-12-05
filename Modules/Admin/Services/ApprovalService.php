<?php

namespace Modules\Admin\Services;

use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\ApprovalRequest;
use Modules\Billing\Enums\WalletTransactionReason;
use Modules\Billing\Models\Wallet;
use Modules\Billing\Services\WalletService;
use RuntimeException;

/**
 * Maker-checker for sensitive money actions. A request is created by one
 * admin and must be approved by a DIFFERENT admin before it executes.
 */
class ApprovalService
{
    public function __construct(private WalletService $wallets) {}

    /** Create a pending wallet-adjustment request (nothing moves yet). */
    public function requestWalletAdjustment(int $requestedBy, int $walletId, string $direction, string $amount, string $reason): ApprovalRequest
    {
        abort_unless(in_array($direction, ['credit', 'debit'], true), 422, 'direction must be credit or debit.');
        $money = Money::of($amount);
        abort_if($money->isZero() || $money->isNegative(), 422, 'amount must be positive.');
        abort_unless(Wallet::query()->whereKey($walletId)->exists(), 404, 'Wallet not found.');

        return ApprovalRequest::query()->create([
            'type' => ApprovalRequest::TYPE_WALLET_ADJUSTMENT,
            'payload' => [
                'wallet_id' => $walletId,
                'direction' => $direction,
                'amount' => $money->toString(),
            ],
            'status' => 'pending',
            'requested_by' => $requestedBy,
            'reason' => $reason,
        ]);
    }

    /**
     * Approve and execute. The reviewer must differ from the requester —
     * that is the whole point of maker-checker.
     */
    public function approve(ApprovalRequest $request, int $reviewerId): ApprovalRequest
    {
        abort_unless($request->status === 'pending', 409, 'Request is not pending.');
        abort_if($request->requested_by === $reviewerId, 403, 'The requester cannot approve their own request.');

        return DB::transaction(function () use ($request, $reviewerId): ApprovalRequest {
            if ($request->type === ApprovalRequest::TYPE_WALLET_ADJUSTMENT) {
                $this->executeWalletAdjustment($request);
            } else {
                throw new RuntimeException("Unknown approval type [{$request->type}].");
            }

            $request->update([
                'status' => 'approved',
                'reviewed_by' => $reviewerId,
                'resolved_at' => now(),
            ]);

            return $request->refresh();
        });
    }

    public function reject(ApprovalRequest $request, int $reviewerId, string $note): ApprovalRequest
    {
        abort_unless($request->status === 'pending', 409, 'Request is not pending.');
        abort_if($request->requested_by === $reviewerId, 403, 'The requester cannot reject their own request.');

        $request->update([
            'status' => 'rejected',
            'reviewed_by' => $reviewerId,
            'resolution_note' => $note,
            'resolved_at' => now(),
        ]);

        return $request->refresh();
    }

    private function executeWalletAdjustment(ApprovalRequest $request): void
    {
        $payload = $request->payload;
        $wallet = Wallet::query()->lockForUpdate()->findOrFail($payload['wallet_id']);
        $amount = Money::of($payload['amount']);
        $reason = WalletTransactionReason::Adjustment;

        $entry = $payload['direction'] === 'credit'
            ? $this->wallets->credit($wallet, $amount, $reason, 'approval_request', $request->id)
            : $this->wallets->debit($wallet, $amount, $reason, 'approval_request', $request->id);

        $request->result_reference_id = $entry->id;
        $request->save();
    }
}
