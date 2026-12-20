<?php

declare(strict_types=1);

namespace App\Billing;

use App\Apply\ApplyId;
use App\Audit\AuditLogger;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PaymentProof;
use App\Models\PlanOrder;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\BillingReminder;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * OB-4 (Srini, 20 Dec 2026: "after I pay by EFT there is no option to upload the receipt"): the academy uploads its
 * proof of payment on the invoice. The seats start at once (Srini chose this so learners can be enrolled straight
 * away); HQ then confirms it, which records the EFT payment, or rejects it with a reason. While a rejected proof is
 * unresolved the academy cannot buy or enrol new learners (as with an overdue invoice); learners already enrolled
 * keep learning. Proofs are stored encrypted, never public.
 */
final class PaymentProofs
{
    public function __construct(
        private readonly ApplyId $files,
        private readonly LicenceOrders $orders,
        private readonly PlanCheckout $plans,
        private readonly Payments $payments,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    public function upload(Invoice $invoice, UploadedFile $file, Carbon $paidOn, ?string $reference, User $actor): PaymentProof
    {
        if ($invoice->status !== Invoice::ISSUED) {
            throw ValidationException::withMessages(['invoice' => "Invoice {$invoice->number} is already {$invoice->status}."]);
        }
        if (ApplyId::mime($file) === null) {
            throw ValidationException::withMessages(['file' => 'Upload the proof as a PDF or a photo (JPEG or PNG), up to 8 MB.']);
        }
        $path = $this->files->store($file, 'proofs');

        return DB::transaction(function () use ($invoice, $path, $paidOn, $reference, $actor): PaymentProof {
            $proof = PaymentProof::query()->create(['invoice_id' => $invoice->id, 'path' => $path, 'status' => PaymentProof::PENDING, 'paid_on' => $paidOn,
                'reference' => $reference !== null && trim($reference) !== '' ? trim($reference) : null, 'uploaded_by' => $actor->id]);
            // The seats start now; HQ checks the proof afterwards.
            if ($invoice->order_id !== null) {
                $this->orders->fulfil(Order::query()->findOrFail($invoice->order_id));
            }
            if ($invoice->plan_order_id !== null) {
                $this->plans->open(PlanOrder::query()->findOrFail($invoice->plan_order_id));
            }
            $this->audit->record('billing.proof_uploaded', $invoice, null, ['invoice' => $invoice->number], $actor);

            return $proof;
        });
    }

    /** HQ: the money arrived. Records the EFT payment for what is still owed. */
    public function confirm(Invoice $invoice, User $actor): void
    {
        $proof = $this->pending($invoice);
        $this->payments->recordEft($invoice, $invoice->balanceCents(), $proof->reference ?? $invoice->number, $proof->paid_on, $actor);
        $this->context->runAs($invoice->tenant, fn () => $proof->update(['status' => PaymentProof::CONFIRMED, 'checked_at' => now(), 'checked_by' => $actor->id]));
        $this->audit->record('billing.proof_confirmed', $invoice, null, ['invoice' => $invoice->number], $actor);
    }

    /** HQ: the money did not arrive (or the proof is wrong). The academy is told why and can upload again. */
    public function reject(Invoice $invoice, string $reason, User $actor): void
    {
        $proof = $this->pending($invoice);
        $reason = mb_substr(trim($reason), 0, 300);
        $this->context->runAs($invoice->tenant, fn () => $proof->update(['status' => PaymentProof::REJECTED, 'note' => $reason, 'checked_at' => now(), 'checked_by' => $actor->id]));
        $this->audit->record('billing.proof_rejected', $invoice, null, ['invoice' => $invoice->number, 'reason' => $reason], $actor);
        /** @var Tenant $tenant */
        $tenant = $invoice->tenant;
        $email = $tenant->billing_email ?? $tenant->contact_email;
        if ($email !== null) {
            rescue(fn () => Notification::route('mail', $email)->notify(new BillingReminder("Proof of payment not accepted: {$invoice->number}",
                "We could not match your proof of payment for invoice {$invoice->number} to a payment: {$reason} Please upload the correct proof on the invoice, or pay online. Until then your academy cannot buy seats or enrol new learners; learners already enrolled keep learning.")), report: true);
        }
    }

    /** The latest proof on an invoice, if any (HQ sees every academy's; an academy only its own). */
    public function latest(Invoice $invoice): ?PaymentProof
    {
        return $this->context->runAs($invoice->tenant, fn () => PaymentProof::query()->where('invoice_id', $invoice->id)->latest()->first());
    }

    private function pending(Invoice $invoice): PaymentProof
    {
        $proof = $this->latest($invoice);
        if ($invoice->status !== Invoice::ISSUED || $proof === null || $proof->status !== PaymentProof::PENDING) {
            throw ValidationException::withMessages(['invoice' => 'There is no proof of payment waiting to be checked on this invoice.']);
        }

        return $proof;
    }
}
