<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentInvoiceResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'inv_number' => $this->inv_number,
            'installment_number' => $this->installment_number,
            'amount_due' => number_format(($this->amount_due - $this->amount_paid), 2),
            'amount_paid' => number_format($this->amount_paid, 2),
            'remaining_balance' => number_format($this->amount_due - $this->amount_paid, 2),
            'status' => $this->status,
            // Set when this monthly invoice was collected as part of a
            // consolidated (advance-month) payment.
            'consolidated_payment_invoice_id' => $this->consolidated_payment_invoice_id,
            'payment_method' => $this->payment_method,
            'paid_at' => $this->paid_at
              ? Carbon::parse($this->paid_at)->format('F j, Y h:i A')
              : null,
            // Method-specific details stored on the invoice. Cash payments
            // leave all of these null; the UI hides them entirely for cash.
            'account_name' => $this->account_name,
            'reference_number' => $this->reference_number,
            'bank_name' => $this->bank_name,
            'card_type' => $this->card_type,
            'check_number' => $this->check_number,
            'check_date' => $this->check_date
              ? Carbon::parse($this->check_date)->format('F j, Y')
              : null,
            'notes' => $this->notes,

            // Calculated due date based on payment schedule
            'due_date' => $this->calculateDueDate(),
            'is_overdue' => $this->isOverdue(),
            'created_at' => Carbon::parse($this->created_at)->format('F j, Y h:i A'),
        ];
    }

    /**
     * Calculate due date based on payment schedule.
     */
    private function calculateDueDate(): ?string
    {
        $detail = $this->clientPackageDetail;
        if (! $detail) {
            return null;
        }

        $startDate = Carbon::parse($detail->payment_start_date);
        $mode = $detail->payment_frequency;
        $installmentNumber = $this->installment_number;

        $dueDate = match ($mode) {
            'monthly' => $startDate->copy()->addMonths($installmentNumber),
            'quarterly' => $startDate->copy()->addMonths($installmentNumber * 3),
            'annually' => $startDate->copy()->addYears($installmentNumber),
            'one_time_payment' => $startDate->copy(),
            default => $startDate->copy(),
        };

        return $dueDate->format('F j, Y');
    }

    /**
     * Check if invoice is overdue.
     */
    private function isOverdue(): bool
    {
        if ($this->status === 'paid' || $this->status === 'cancelled') {
            return false;
        }

        $dueDate = $this->calculateDueDate();
        if (! $dueDate) {
            return false;
        }

        return Carbon::parse($dueDate)->isPast();
    }
}
