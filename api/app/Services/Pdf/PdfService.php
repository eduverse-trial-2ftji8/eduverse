<?php

namespace App\Services\Pdf;

use App\Models\Certificate;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tenant;
use TCPDF;

/**
 * Server side PDF documents.
 *
 * TCPDF renders Arabic natively (shaping + bidi) once the document is switched
 * to RTL, so the same document can carry Arabic labels and Latin numbers
 * without an external rendering service.
 */
class PdfService
{
    protected string $font = 'aealarabiya';

    public function invoice(Invoice $invoice, ?Tenant $tenant = null): string
    {
        $pdf = $this->document('P');
        $pdf->AddPage();

        $this->letterhead($pdf, $tenant, $this->t('فاتورة ضريبية', 'Tax invoice'), $invoice->number);

        $student = $invoice->student;
        $pdf->SetFont($this->font, '', 11);
        $this->row($pdf, $this->t('الطالب', 'Student'), $student?->name ?? '-');
        $this->row($pdf, $this->t('البريد', 'Email'), $student?->email ?? '-');
        $this->row($pdf, $this->t('تاريخ الإصدار', 'Issued'), optional($invoice->issued_at)->toDateString() ?? now()->toDateString());
        $this->row($pdf, $this->t('تاريخ الاستحقاق', 'Due'), optional($invoice->due_at)->toDateString() ?? '-');

        $pdf->Ln(4);
        $this->tableHeader($pdf, [
            $this->t('البيان', 'Description'),
            $this->t('المبلغ', 'Amount'),
        ]);

        $course = $invoice->course?->title ?? $this->t('اشتراك تعليمي', 'Course subscription');
        $this->tableRow($pdf, [$course, $this->money((float) $invoice->subtotal, $invoice->currency)]);

        if ((float) $invoice->discount > 0) {
            $this->tableRow($pdf, [$this->t('خصم', 'Discount'), '- '.$this->money((float) $invoice->discount, $invoice->currency)]);
        }

        if ((float) $invoice->tax > 0) {
            $this->tableRow($pdf, [$this->t('ضريبة', 'Tax'), $this->money((float) $invoice->tax, $invoice->currency)]);
        }

        $pdf->Ln(3);
        $pdf->SetFont($this->font, '', 13);
        $pdf->Cell(0, 10, $this->t('الإجمالي: ', 'Total: ').$this->money((float) $invoice->total, $invoice->currency), 1, 1, 'R', false);

        $pdf->Ln(4);
        $pdf->SetFont($this->font, '', 9);
        $pdf->MultiCell(0, 6, $this->t(
            'هذه الفاتورة صادرة إلكترونيًا من منصة EDUVERSE. رقم الفاتورة: ',
            'This invoice was issued electronically by EDUVERSE. Invoice number: '
        ).$invoice->number, 0, 'R');

        return $this->output($pdf);
    }

    public function receipt(Payment $payment, Invoice $invoice, ?Tenant $tenant = null): string
    {
        $pdf = $this->document('P');
        $pdf->AddPage();

        $this->letterhead($pdf, $tenant, $this->t('إيصال دفع', 'Payment receipt'), $invoice->number);

        $pdf->SetFont($this->font, '', 11);
        $this->row($pdf, $this->t('الطالب', 'Student'), $invoice->student?->name ?? '-');
        $this->row($pdf, $this->t('المبلغ المدفوع', 'Amount paid'), $this->money((float) $payment->amount, $payment->currency ?: $invoice->currency));
        $this->row($pdf, $this->t('طريقة الدفع', 'Provider'), $payment->provider);
        $this->row($pdf, $this->t('مرجع العملية', 'Reference'), (string) ($payment->provider_ref ?? $payment->id));
        $this->row($pdf, $this->t('التاريخ', 'Date'), ($payment->paid_at ?? now())->toDateTimeString());

        $pdf->Ln(6);
        $pdf->SetFont($this->font, '', 9);
        $pdf->MultiCell(0, 6, $this->t('شكرًا لدفعك. هذا الإيصال يثبت إتمام العملية.', 'Thank you. This receipt confirms the completed payment.'), 0, 'R');

        return $this->output($pdf);
    }

    public function certificate(Certificate $certificate, string $verifyUrl): string
    {
        $pdf = $this->document('L');
        $pdf->AddPage();

        $pdf->SetDrawColor(37, 99, 235);
        $pdf->SetLineWidth(1.2);
        $pdf->Rect(8, 8, $pdf->getPageWidth() - 16, $pdf->getPageHeight() - 16);
        $pdf->SetLineWidth(0.3);
        $pdf->Rect(12, 12, $pdf->getPageWidth() - 24, $pdf->getPageHeight() - 24);

        $pdf->SetY(26);
        $pdf->SetFont($this->font, '', 24);
        $pdf->Cell(0, 14, $this->t('شهادة إتمام', 'Certificate of completion'), 0, 1, 'C');

        $pdf->SetFont($this->font, '', 13);
        $pdf->Cell(0, 10, $this->t('تشهد المنصة بأن', 'This certifies that'), 0, 1, 'C');

        $pdf->SetFont($this->font, '', 22);
        $pdf->Cell(0, 16, (string) ($certificate->meta['student_name'] ?? ''), 0, 1, 'C');

        $pdf->SetFont($this->font, '', 13);
        $pdf->Cell(0, 10, $this->t('قد أتم بنجاح كورس', 'has successfully completed the course'), 0, 1, 'C');

        $pdf->SetFont($this->font, '', 18);
        $pdf->Cell(0, 14, (string) ($certificate->meta['course_title'] ?? ''), 0, 1, 'C');

        $pdf->SetFont($this->font, '', 11);
        $pdf->Cell(0, 10, $this->t('الرقم التسلسلي: ', 'Serial: ').$certificate->serial, 0, 1, 'C');
        $pdf->Cell(0, 8, $this->t('تاريخ الإصدار: ', 'Issued: ').optional($certificate->issued_at)->toDateString(), 0, 1, 'C');

        $pdf->write2DBarcode($verifyUrl, 'QRCODE,M', 20, $pdf->getPageHeight() - 60, 35, 35, [], 'N');
        $pdf->SetXY(60, $pdf->getPageHeight() - 45);
        $pdf->SetFont($this->font, '', 8);
        $pdf->MultiCell(100, 5, $this->t('للتحقق: ', 'Verify: ').$verifyUrl, 0, 'R');

        return $this->output($pdf);
    }

    public function financeReport(Tenant $tenant, array $summary, string $period): string
    {
        $pdf = $this->document('P');
        $pdf->AddPage();

        $this->letterhead($pdf, $tenant, $this->t('تقرير مالي', 'Financial report'), $period);

        $pdf->SetFont($this->font, '', 11);
        foreach ($summary['lines'] as $line) {
            $this->row($pdf, $line['label'], $line['value']);
        }

        $pdf->Ln(6);
        $this->tableHeader($pdf, [$this->t('الشهر', 'Month'), $this->t('الإيراد', 'Revenue')]);
        foreach ($summary['months'] as $month) {
            $this->tableRow($pdf, [$month['month'], $this->money((float) $month['revenue'], $tenant->currency ?? 'EGP')]);
        }

        return $this->output($pdf);
    }

    protected function document(string $orientation): TCPDF
    {
        $pdf = new TCPDF($orientation, 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('EDUVERSE');
        $pdf->SetAuthor(config('eduverse.pdf.company', 'EDUVERSE'));
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->setRTL(true);
        $pdf->SetFont($this->font, '', 11);

        return $pdf;
    }

    protected function letterhead(TCPDF $pdf, ?Tenant $tenant, string $title, string $reference): void
    {
        $pdf->SetFont($this->font, '', 18);
        $pdf->Cell(0, 10, $tenant?->display_name ?: ($tenant?->name ?? config('app.name')), 0, 1, 'R');

        $pdf->SetFont($this->font, '', 13);
        $pdf->Cell(0, 8, $title, 0, 1, 'R');

        $pdf->SetFont($this->font, '', 10);
        $pdf->Cell(0, 6, $this->t('المرجع: ', 'Reference: ').$reference, 0, 1, 'R');
        $pdf->Ln(2);
        $pdf->Line(15, $pdf->GetY(), $pdf->getPageWidth() - 15, $pdf->GetY());
        $pdf->Ln(3);
    }

    protected function tableHeader(TCPDF $pdf, array $cells): void
    {
        $pdf->SetFont($this->font, '', 11);
        $pdf->SetFillColor(241, 245, 249);
        $width = $pdf->getPageWidth() - 30;
        $first = $width * 0.68;

        $pdf->Cell($first, 9, $cells[0], 1, 0, 'R', true);
        $pdf->Cell($width - $first, 9, $cells[1], 1, 1, 'R', true);
    }

    protected function tableRow(TCPDF $pdf, array $cells): void
    {
        $pdf->SetFont($this->font, '', 11);
        $width = $pdf->getPageWidth() - 30;
        $first = $width * 0.68;

        $pdf->Cell($first, 9, $cells[0], 1, 0, 'R');
        $pdf->Cell($width - $first, 9, $cells[1], 1, 1, 'R');
    }

    protected function row(TCPDF $pdf, string $label, string $value): void
    {
        $pdf->Cell(45, 8, $label, 0, 0, 'R');
        $pdf->Cell(0, 8, $value, 0, 1, 'R');
    }

    protected function money(float $amount, ?string $currency): string
    {
        return number_format($amount, 2).' '.($currency ?: 'EGP');
    }

    protected function t(string $ar, string $en): string
    {
        return app()->getLocale() === 'en' ? $en : $ar;
    }

    protected function output(TCPDF $pdf): string
    {
        return $pdf->Output('', 'S');
    }
}
