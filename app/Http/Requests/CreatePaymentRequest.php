<?php

namespace App\Http\Requests;

use App\Services\Payment\DTOs\PaymentRequestDTO;
use Illuminate\Foundation\Http\FormRequest;

class CreatePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'order_id'       => ['required', 'string', 'max:50', 'unique:payments,order_id'],
            'amount'         => ['required', 'integer', 'min:1000'],
            'channel'        => ['required', 'string', 'in:' . implode(',', PaymentRequestDTO::SUPPORTED_CHANNELS)],
            'customer_name'  => ['required', 'string', 'max:100'],
            'customer_phone' => ['required', 'string', 'regex:/^(\+62|62|0)[0-9]{8,12}$/'],
            'customer_email' => ['required', 'email'],
            'va_bank'        => ['required_if:channel,virtual_account', 'nullable', 'string', 'in:BCA,BNI,BRI,MANDIRI,PERMATA'],
            'description'    => ['nullable', 'string', 'max:255'],
            'items'          => ['nullable', 'array'],
            'items.*.name'   => ['required_with:items', 'string'],
            'items.*.qty'    => ['required_with:items', 'integer', 'min:1'],
            'items.*.price'  => ['required_with:items', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'order_id.unique'        => 'Order ID sudah digunakan.',
            'amount.min'             => 'Minimum pembayaran adalah Rp 1.000.',
            'channel.in'             => 'Channel pembayaran tidak valid.',
            'customer_phone.regex'   => 'Format nomor telepon tidak valid.',
            'va_bank.required_if'    => 'Bank wajib dipilih untuk pembayaran Virtual Account.',
        ];
    }
}
