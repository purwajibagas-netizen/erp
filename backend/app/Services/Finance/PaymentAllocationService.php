<?php

namespace App\Services\Finance;

use App\Models\CustomerReceipt;
use App\Models\CustomerReceiptAllocation;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\SupplierPayment;
use App\Models\SupplierPaymentAllocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentAllocationService
{
    public function allocateCustomerReceipt(int $receiptId, int $invoiceId, string $amount): CustomerReceiptAllocation
    {
        $this->assertAmount($amount);

        return DB::transaction(function () use ($receiptId, $invoiceId, $amount): CustomerReceiptAllocation {
            $receipt = CustomerReceipt::query()->lockForUpdate()->findOrFail($receiptId);
            $invoice = SalesInvoice::query()->lockForUpdate()->findOrFail($invoiceId);

            if ($receipt->status !== 'posted' || $invoice->status !== 'posted') {
                throw ValidationException::withMessages(['status' => ['Receipt dan Sales Invoice harus berstatus posted sebelum alokasi.']]);
            }
            if ((int) $receipt->customer_id !== (int) $invoice->customer_id
                || (int) $receipt->currency_id !== (int) $invoice->currency_id) {
                throw ValidationException::withMessages(['invoice_id' => ['Customer dan mata uang receipt harus sama dengan Sales Invoice.']]);
            }

            $receiptAllocated = (string) CustomerReceiptAllocation::query()->where('customer_receipt_id', $receipt->id)->sum('allocated_amount');
            $invoiceAllocated = (string) CustomerReceiptAllocation::query()->where('sales_invoice_id', $invoice->id)->sum('allocated_amount');
            $receiptAvailable = bcsub((string) $receipt->amount, $receiptAllocated, 4);
            $invoiceOutstanding = bcsub((string) $invoice->grand_total, $invoiceAllocated, 4);
            if (bccomp($amount, $receiptAvailable, 4) > 0) {
                throw ValidationException::withMessages(['allocated_amount' => ['Alokasi melebihi sisa Customer Receipt.']]);
            }
            if (bccomp($amount, $invoiceOutstanding, 4) > 0) {
                throw ValidationException::withMessages(['allocated_amount' => ['Alokasi melebihi outstanding Sales Invoice.']]);
            }

            $allocation = CustomerReceiptAllocation::query()
                ->where('customer_receipt_id', $receipt->id)
                ->where('sales_invoice_id', $invoice->id)
                ->lockForUpdate()
                ->first();
            if ($allocation) {
                $allocation->allocated_amount = bcadd((string) $allocation->allocated_amount, $amount, 4);
                $allocation->save();
                return $allocation;
            }

            return CustomerReceiptAllocation::query()->create([
                'customer_receipt_id' => $receipt->id,
                'sales_invoice_id' => $invoice->id,
                'allocated_amount' => $amount,
            ]);
        }, 3);
    }

    public function allocateSupplierPayment(int $paymentId, int $invoiceId, string $amount): SupplierPaymentAllocation
    {
        $this->assertAmount($amount);

        return DB::transaction(function () use ($paymentId, $invoiceId, $amount): SupplierPaymentAllocation {
            $payment = SupplierPayment::query()->lockForUpdate()->findOrFail($paymentId);
            $invoice = PurchaseInvoice::query()->lockForUpdate()->findOrFail($invoiceId);

            if ($payment->status !== 'posted' || $invoice->status !== 'posted') {
                throw ValidationException::withMessages(['status' => ['Supplier Payment dan Purchase Invoice harus berstatus posted sebelum alokasi.']]);
            }
            if ((int) $payment->supplier_id !== (int) $invoice->supplier_id
                || (int) $payment->currency_id !== (int) $invoice->currency_id) {
                throw ValidationException::withMessages(['invoice_id' => ['Supplier dan mata uang payment harus sama dengan Purchase Invoice.']]);
            }

            $this->assertAmount($amount);
            $paymentAllocated = (string) SupplierPaymentAllocation::query()->where('supplier_payment_id', $payment->id)->sum('allocated_amount');
            $invoiceAllocated = (string) SupplierPaymentAllocation::query()->where('purchase_invoice_id', $invoice->id)->sum('allocated_amount');
            $paymentAvailable = bcsub((string) $payment->amount, $paymentAllocated, 4);
            $invoiceOutstanding = bcsub((string) $invoice->grand_total, $invoiceAllocated, 4);
            if (bccomp($amount, $paymentAvailable, 4) > 0) {
                throw ValidationException::withMessages(['allocated_amount' => ['Alokasi melebihi sisa Supplier Payment.']]);
            }
            if (bccomp($amount, $invoiceOutstanding, 4) > 0) {
                throw ValidationException::withMessages(['allocated_amount' => ['Alokasi melebihi outstanding Purchase Invoice.']]);
            }

            $allocation = SupplierPaymentAllocation::query()
                ->where('supplier_payment_id', $payment->id)
                ->where('purchase_invoice_id', $invoice->id)
                ->lockForUpdate()
                ->first();
            if ($allocation) {
                $allocation->allocated_amount = bcadd((string) $allocation->allocated_amount, $amount, 4);
                $allocation->save();
                return $allocation;
            }

            return SupplierPaymentAllocation::query()->create([
                'supplier_payment_id' => $payment->id,
                'purchase_invoice_id' => $invoice->id,
                'allocated_amount' => $amount,
            ]);
        }, 3);
    }

    private function assertAmount(string $amount): void
    {
        if (!preg_match('/^\\d{1,16}(?:\\.\\d{1,4})?$/', $amount) || bccomp($amount, '0.0000', 4) <= 0) {
            throw ValidationException::withMessages(['allocated_amount' => ['Nilai alokasi harus berupa angka positif dengan maksimal 16 digit integer dan 4 digit desimal.']]);
        }
    }
}
