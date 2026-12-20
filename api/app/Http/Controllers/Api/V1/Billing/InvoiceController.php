<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Billing;

use App\Apply\ApplyId;
use App\Billing\BillingPresenter;
use App\Billing\InvoicePdf;
use App\Billing\PaymentProofs;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/** Provider: its invoices, with PDF downloads of invoices and credit notes. */
final class InvoiceController extends Controller
{
    public function __construct(private readonly InvoicePdf $pdf) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => Invoice::query()->latest('issue_date')->latest('number')->limit(200)->with('proofs')->get()->map(fn (Invoice $i) => BillingPresenter::invoice($i))->all()]);
    }

    public function show(Invoice $invoice): JsonResponse
    {
        return response()->json(['data' => BillingPresenter::invoice($invoice, true)]);
    }

    public function pdf(Invoice $invoice): Response
    {
        return self::download($this->pdf, $invoice, false);
    }

    public function creditNotePdf(Invoice $invoice): Response
    {
        return self::download($this->pdf, $invoice, true);
    }

    /** OB-4: upload a proof of EFT payment; the seats start at once and HQ checks it. */
    public function proof(Request $request, Invoice $invoice, PaymentProofs $proofs): JsonResponse
    {
        $data = $request->validate(['file' => ['required', 'file', 'max:8192'], 'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:-1 year'], 'reference' => ['nullable', 'string', 'max:120']]);
        /** @var User $actor */
        $actor = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $proofs->upload($invoice, $file, Carbon::parse((string) $data['paid_on']), $data['reference'] ?? null, $actor);

        return $this->show($invoice->refresh());
    }

    /** OB-4: the uploaded proof (the academy's own, or HQ's view of it). */
    public static function proofFile(Invoice $invoice): Response
    {
        $proof = app(PaymentProofs::class)->latest($invoice);
        abort_if($proof === null, 404);
        $f = ApplyId::open($proof->path);

        return response($f['data'], 200, ['Content-Type' => $f['mime'], 'Content-Disposition' => 'inline; filename="proof-'.$invoice->number.'"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function showProof(Invoice $invoice): Response
    {
        return self::proofFile($invoice);
    }

    public static function download(InvoicePdf $pdf, Invoice $invoice, bool $credit): Response
    {
        $note = $credit ? $invoice->creditNote()->firstOrFail() : null;
        $name = ($note->number ?? $invoice->number).'.pdf';

        return response($pdf->render($invoice, $note), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$name}\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
