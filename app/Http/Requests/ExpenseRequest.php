<?php

namespace App\Http\Requests;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpenseRequest extends FormRequest
{
    public const MAX_RECEIPTS = 10;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'amount_cents' => Money::toCents($this->input('amount')),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required'],
            'amount_cents' => ['required', 'integer', 'min:1', 'max:99999999999'],
            'spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now()->addYear()->toDateString()],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'category' => ['required', Rule::enum(ExpenseCategory::class)],
            'description' => ['nullable', 'string', 'max:255'],
            'receipts' => ['nullable', 'array', 'max:'.self::MAX_RECEIPTS],
            'receipts.*' => ['file', 'mimes:jpg,jpeg,png,webp,heic,heif,gif', 'max:10240'],
            // An invoice consulted in the SRI dialog, linked to this expense.
            'electronic_document_id' => [
                'nullable',
                'integer',
                Rule::exists('electronic_documents', 'id')->where('user_id', $this->user()?->id),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required' => 'Ingresa el monto.',
            'amount_cents.required' => 'El monto no es válido. Usa un número como 12.50',
            'amount_cents.integer' => 'El monto no es válido. Usa un número como 12.50',
            'amount_cents.min' => 'El monto debe ser mayor a 0.',
            'amount_cents.max' => 'El monto es demasiado grande.',
            'spent_on.required' => 'Elige la fecha.',
            'spent_on.date_format' => 'La fecha no es válida.',
            'spent_on.before_or_equal' => 'La fecha está demasiado en el futuro.',
            'payment_method.required' => 'Elige cómo pagaste.',
            'payment_method.enum' => 'Forma de pago no válida.',
            'category.required' => 'Elige una categoría.',
            'category.enum' => 'Categoría no válida.',
            'description.max' => 'La descripción admite hasta 255 caracteres.',
            'receipts.max' => 'Puedes subir hasta '.self::MAX_RECEIPTS.' imágenes por gasto.',
            'receipts.*.mimes' => 'Solo se aceptan imágenes (JPG, PNG, WEBP, HEIC).',
            'receipts.*.max' => 'Cada imagen puede pesar hasta 10 MB.',
            'receipts.*.file' => 'No se pudo subir la imagen.',
            'electronic_document_id.exists' => 'La factura del SRI ya no está disponible. Consúltala de nuevo.',
        ];
    }

    /**
     * @return array{amount_cents: int, spent_on: string, payment_method: string, category: string, description: string|null}
     */
    public function expenseData(): array
    {
        /** @var array{amount_cents: int, spent_on: string, payment_method: string, category: string, description?: string|null} $data */
        $data = $this->safe()->only(['amount_cents', 'spent_on', 'payment_method', 'category', 'description']);

        return [
            'amount_cents' => $data['amount_cents'],
            'spent_on' => $data['spent_on'],
            'payment_method' => $data['payment_method'],
            'category' => $data['category'],
            'description' => isset($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null,
        ];
    }
}
