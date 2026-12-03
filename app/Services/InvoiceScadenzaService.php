<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\Invoice;
use Illuminate\Support\Carbon;

class InvoiceScadenzaService
{
    public function syncForInvoice(Invoice $invoice): void
    {
        $invoice->assertDocumentIssued();
        $invoice->loadMissing(['paymentMethod', 'payments', 'advanceRelations']);

        $totalAmount = $this->resolveInvoiceAmount($invoice);
        $paymentMethod = $invoice->paymentMethod;

        $invoice->getConnection()->transaction(function () use ($invoice, $paymentMethod, $totalAmount) {
            $invoice->scadenze()->delete();

            if (!$paymentMethod || $totalAmount <= 0) {
                return;
            }

            $invoiceDate = $invoice->invoice_date instanceof Carbon
                ? $invoice->invoice_date->copy()
                : Carbon::parse($invoice->invoice_date);

            $installmentDays = $this->extractInstallmentDays($paymentMethod->installment_plan);
            $installmentAmounts = $this->splitAmounts($totalAmount, count($installmentDays));
            $paidAmounts = $this->splitPaidAmounts((float) $invoice->payments->sum('importo'), $installmentAmounts);
            $companySettingId = CompanySetting::active()?->id;
            $baseDate = $this->resolveBaseDate($invoiceDate, $paymentMethod->due_reference);
            $additionalDays = max(0, (int) ($paymentMethod->additional_days ?? 0));
            $installmentCount = count($installmentDays);

            foreach ($installmentDays as $index => $days) {
                $importo = $installmentAmounts[$index] ?? 0.0;
                $importoPagato = $paidAmounts[$index] ?? 0.0;
                $residuo = max(0, round($importo - $importoPagato, 2));

                $invoice->scadenze()->create([
                    'company_setting_id' => $companySettingId,
                    'data_scadenza' => $baseDate->copy()->addDays($days + $additionalDays)->toDateString(),
                    'importo' => $importo,
                    'importo_pagato' => $importoPagato,
                    'stato' => $residuo <= 0.00001 ? 'paid' : ($importoPagato > 0 ? 'partial' : 'open'),
                    'descrizione' => $this->buildDescription($paymentMethod->name, $index + 1, $installmentCount),
                    'meta' => [
                        'source' => 'active_invoice_payment_method',
                        'payment_method_id' => $paymentMethod->id,
                        'payment_method_name' => $paymentMethod->name,
                        'method_type' => $paymentMethod->method_type,
                        'installment_plan' => $paymentMethod->installment_plan,
                        'due_reference' => $paymentMethod->due_reference,
                        'additional_days' => $additionalDays,
                        'installment_number' => $index + 1,
                        'installment_count' => $installmentCount,
                        'days_offset' => $days,
                        'generated_at' => now()->toDateTimeString(),
                    ],
                ]);
            }
        });
    }

    private function resolveInvoiceAmount(Invoice $invoice): float
    {
        if ($invoice->isAdvance()) {
            return round((float) ($invoice->advance_amount ?? $invoice->total ?? 0), 2);
        }

        if ($invoice->isFinal()) {
            $usedAdvances = (float) $invoice->advanceRelations->sum('amount_used');

            return round(max(0, (float) $invoice->total - $usedAdvances), 2);
        }

        return round((float) ($invoice->total ?? 0), 2);
    }

    private function extractInstallmentDays(?string $plan): array
    {
        $plan = trim((string) $plan);

        if ($plan === '') {
            return [0];
        }

        $days = array_values(array_filter(array_map(static function ($part) {
            $part = trim((string) $part);

            return is_numeric($part) ? (int) $part : null;
        }, explode('/', $plan)), static fn ($value) => $value !== null));

        return !empty($days) ? $days : [0];
    }

    private function resolveBaseDate(Carbon $invoiceDate, ?string $dueReference): Carbon
    {
        $reference = strtoupper(trim((string) $dueReference));

        if ($reference === 'FM') {
            return $invoiceDate->copy()->endOfMonth()->startOfDay();
        }

        return $invoiceDate->copy()->startOfDay();
    }

    private function splitAmounts(float $total, int $count): array
    {
        $count = max(1, $count);
        $totalCents = (int) round($total * 100);
        $baseCents = intdiv($totalCents, $count);
        $remainder = $totalCents - ($baseCents * $count);
        $amounts = [];

        for ($i = 0; $i < $count; $i++) {
            $current = $baseCents;
            if ($i === $count - 1) {
                $current += $remainder;
            }

            $amounts[] = round($current / 100, 2);
        }

        return $amounts;
    }

    private function splitPaidAmounts(float $paidTotal, array $installmentAmounts): array
    {
        $remainingPaidCents = max(0, (int) round($paidTotal * 100));
        $allocations = [];

        foreach ($installmentAmounts as $amount) {
            $installmentCents = max(0, (int) round(((float) $amount) * 100));
            $allocated = min($remainingPaidCents, $installmentCents);
            $allocations[] = round($allocated / 100, 2);
            $remainingPaidCents -= $allocated;
        }

        return $allocations;
    }

    private function buildDescription(string $paymentMethodName, int $number, int $count): string
    {
        if ($count <= 1) {
            return 'Scadenza fattura · ' . $paymentMethodName;
        }

        return sprintf('Scadenza %d/%d · %s', $number, $count, $paymentMethodName);
    }
}
