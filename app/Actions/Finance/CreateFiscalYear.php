<?php

namespace App\Actions\Finance;

use App\Models\FiscalYear;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateFiscalYear
{
    /** @param array{label: string, starts_on: string, ends_on: string} $attributes */
    public function execute(array $attributes): FiscalYear
    {
        try {
            return DB::transaction(static function () use ($attributes): FiscalYear {
                return FiscalYear::query()->create([
                    'label' => $attributes['label'],
                    'starts_on' => $attributes['starts_on'],
                    'ends_on' => $attributes['ends_on'],
                ]);
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                $message = $exception->getMessage();

                if (str_contains($message, 'fiscal_years_label_ci_unique')) {
                    throw ValidationException::withMessages([
                        'label' => 'A fiscal year with this label already exists.',
                    ]);
                }

                throw ValidationException::withMessages([
                    'starts_on' => 'A fiscal year covering this June 1 to May 31 period already exists.',
                ]);
            }

            if ($exception->getCode() === '23514') {
                throw ValidationException::withMessages([
                    'starts_on' => 'A fiscal year must span June 1 through May 31 of the following calendar year.',
                ]);
            }

            throw $exception;
        }
    }
}
