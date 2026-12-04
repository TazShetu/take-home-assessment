<?php

namespace App\Http\Requests\Admin;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UsageReportRequest extends FormRequest
{
    /** Pixelforge's GET /v1/usage accepts at most 92 days, both ends included. */
    public const MAX_RANGE_DAYS = 92;

    public const DEFAULT_RANGE_DAYS = 30;

    /**
     * An invalid range shows the default report with the error, instead of
     * going back to a page that may not be the report.
     *
     * @var string
     */
    protected $redirectRoute = 'admin.usage';

    /**
     * Checked before validation, so other users never learn the rules.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('viewAdminReport') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'start' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'end' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:start'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'start.date_format' => 'Enter the start date as YYYY-MM-DD.',
            'end.date_format' => 'Enter the end date as YYYY-MM-DD.',
            'start.before_or_equal' => 'The start date cannot be in the future.',
            'end.before_or_equal' => 'The end date cannot be in the future.',
            'end.after_or_equal' => 'The end date must be on or after the start date.',
        ];
    }

    /**
     * The range limit needs both dates, including the defaults.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $days = (int) $this->startDate()->diffInDays($this->endDate()) + 1;

                if ($days > self::MAX_RANGE_DAYS) {
                    $validator->errors()->add('end', 'Choose a range of at most '.self::MAX_RANGE_DAYS." days. This one has {$days}.");
                }
            },
        ];
    }

    /**
     * The first day of the report, in UTC. Defaults to 30 days ending on the
     * end date.
     */
    public function startDate(): CarbonImmutable
    {
        $start = $this->query('start');

        return is_string($start) && $start !== ''
            ? CarbonImmutable::createFromFormat('!Y-m-d', $start, 'UTC')
            : $this->endDate()->subDays(self::DEFAULT_RANGE_DAYS - 1);
    }

    /**
     * The last day of the report, in UTC. Defaults to today.
     */
    public function endDate(): CarbonImmutable
    {
        $end = $this->query('end');

        return is_string($end) && $end !== ''
            ? CarbonImmutable::createFromFormat('!Y-m-d', $end, 'UTC')
            : CarbonImmutable::today('UTC');
    }
}
