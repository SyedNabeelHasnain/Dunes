<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\TaxInvoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

class TaxInvoiceService
{
    public function __construct(
        protected SettingsService $settings,
        protected QrCodeService $qrCode,
    ) {}

    /**
     * Idempotently issue or retrieve the official sequential UAE 5% VAT Tax Invoice for a booking.
     */
    public function issueOrGetForBooking(Booking $booking): TaxInvoice
    {
        $existing = TaxInvoice::where('booking_id', $booking->id)->first();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($booking): TaxInvoice {
            $locked = TaxInvoice::where('booking_id', $booking->id)->lockForUpdate()->first();
            if ($locked) {
                return $locked;
            }

            $year = now('Asia/Dubai')->format('Y');
            $prefix = "DDT-INV-{$year}-";

            $lastNumber = TaxInvoice::where('invoice_number', 'like', $prefix.'%')
                ->lockForUpdate()
                ->orderByDesc('id')
                ->value('invoice_number');

            $nextSeq = 1;
            if (is_string($lastNumber) && preg_match('/^DDT-INV-\d{4}-(\d+)$/', $lastNumber, $m)) {
                $nextSeq = ((int) $m[1]) + 1;
            } else {
                $nextSeq = TaxInvoice::where('invoice_number', 'like', $prefix.'%')->count() + 1;
            }

            $invoiceNumber = $prefix.str_pad((string) $nextSeq, 5, '0', STR_PAD_LEFT);
            while (TaxInvoice::where('invoice_number', $invoiceNumber)->exists()) {
                $nextSeq++;
                $invoiceNumber = $prefix.str_pad((string) $nextSeq, 5, '0', STR_PAD_LEFT);
            }

            $gross = round(max(0.0, (float) $booking->total), 2);
            $net = round($gross / 1.05, 2);
            $vat = round($gross - $net, 2);

            $paidAmount = ($booking->payment_status === 'paid')
                ? $gross
                : round(min($gross, max(0.0, (float) ($booking->payment_amount ?? 0.0))), 2);
            $balanceDue = max(0.0, round($gross - $paidAmount, 2));

            $trn = trim((string) $this->settings->get('company_trn_number', ''));
            if ($trn === '') {
                $trn = '100000000000003';
            }

            return TaxInvoice::create([
                'invoice_number' => $invoiceNumber,
                'booking_id' => $booking->id,
                'trn_number' => $trn,
                'customer_name' => (string) ($booking->name ?: 'Valued Guest'),
                'customer_email' => $booking->email ?: null,
                'customer_phone' => $booking->phone ?: null,
                'currency' => (string) ($booking->currency ?: 'AED'),
                'vat_rate' => 5.00,
                'vat_inclusive' => true,
                'net_taxable_amount' => $net,
                'vat_amount' => $vat,
                'gross_total' => $gross,
                'paid_amount' => $paidAmount,
                'balance_due' => $balanceDue,
                'issued_at' => now('Asia/Dubai'),
            ]);
        });
    }

    /**
     * Render a UAE FTA-compliant A4 PDF Tax Invoice response with local SVG QR and zero remote URLs.
     */
    public function renderPdfResponse(Booking $booking): Response
    {
        $booking->loadMissing(['addons', 'tour', 'tier']);
        $invoice = $this->issueOrGetForBooking($booking);

        $fontsDir = storage_path('fonts');
        if (! is_dir($fontsDir)) {
            @mkdir($fontsDir, 0775, true);
        }

        $qrPayload = Route::has('booking.voucher')
            ? route('booking.voucher', ['reference' => $booking->reference])
            : sprintf(
                'INV:%s|REF:%s|TRN:%s|TOTAL:%.2f %s',
                $invoice->invoice_number,
                $booking->reference,
                $invoice->trn_number,
                $invoice->gross_total,
                $invoice->currency
            );

        $qrSvg = null;
        $qrCodeUrl = null;
        try {
            $qrSvg = $this->qrCode->generateSvg($qrPayload, 130, 1);
            $qrCodeUrl = 'data:image/svg+xml;base64,'.base64_encode($qrSvg);
        } catch (\Throwable $e) {
            Log::warning('QR generation failed for Tax Invoice '.$invoice->invoice_number.': '.$e->getMessage());
        }

        $companyLegalName = trim((string) $this->settings->get('company_legal_name', ''));
        if ($companyLegalName === '') {
            $companyLegalName = 'DUNES DISCOVERY TOURISM LLC';
        }

        $companyTrn = trim((string) ($invoice->trn_number ?: $this->settings->get('company_trn_number', '')));
        if ($companyTrn === '') {
            $companyTrn = '100000000000003';
        }

        $companyMeta = [
            'legal_name' => $companyLegalName,
            'trn_number' => $companyTrn,
            'license_number' => (string) ($this->settings->get('company_license_number') ?: $this->settings->get('site_det_license', '1430583')),
            'email' => (string) $this->settings->get('site_email', 'info@dunesdiscoverytourism.com'),
            'phone' => (string) $this->settings->get('site_phone', '+971 50 245 6056'),
            'address' => (string) $this->settings->get('company_address', 'Dubai, United Arab Emirates'),
        ];

        $pdf = Pdf::loadView('booking.tax-invoice-pdf', [
            'booking' => $booking,
            'invoice' => $invoice,
            'companyMeta' => $companyMeta,
            'qrCodeUrl' => $qrCodeUrl,
            'qrSvg' => $qrSvg,
        ])
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'font_dir' => $fontsDir,
                'font_cache' => $fontsDir,
                'temp_dir' => sys_get_temp_dir(),
                'chroot' => base_path(),
                'isRemoteEnabled' => false,
                'isHtml5ParserEnabled' => true,
                'dpi' => 120,
                'defaultFont' => 'sans-serif',
            ], true);

        $fileName = 'Tax-Invoice-'.$invoice->invoice_number.'-'.$booking->reference.'.pdf';
        $response = $pdf->download($fileName);
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
