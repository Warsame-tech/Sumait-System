<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PurchaseRequestNumbering
{
    /** Controlled width change: keep IDs, original legacy aliases and all decision history. */
    public function convertToFiveDigitFormat(): array
    {
        return DB::transaction(function () {
            $records = DB::table('purchase_requests')->orderBy('id')->lockForUpdate()->get();
            $changes = [];
            foreach ($records as $record) {
                if (! preg_match('/^PR-(\d{4})(\d{6})$/', $record->request_no, $match)) {
                    continue;
                }
                $year = (int) $match[1];
                $sequence = (int) $match[2];
                if ($year !== (int) substr($record->request_date, 0, 4) || $sequence < 1 || $sequence > 99999) {
                    throw new \DomainException('An existing number cannot be converted to the five-digit annual format.');
                }
                $number = sprintf('PR-%04d%05d', $year, $sequence);
                if (DB::table('purchase_requests')->where('id', '!=', $record->id)->where(fn ($q) => $q->where('request_no', $number)->orWhere('legacy_request_no', $number))->exists()) {
                    throw new \DomainException('Five-digit numbering conflicts with an existing reference.');
                }
                DB::table('purchase_requests')->where('id', $record->id)->update(['request_no' => $number, 'legacy_request_no' => $record->legacy_request_no ?? $record->request_no]);
                DB::table('purchase_request_sequences')->insertOrIgnore(['year' => $year, 'last_number' => 0]);
                $counter = DB::table('purchase_request_sequences')->where('year', $year)->lockForUpdate()->first();
                DB::table('purchase_request_sequences')->where('year', $year)->update(['last_number' => max((int) $counter->last_number, $sequence)]);
                $changes[] = ['id' => $record->id, 'previous' => $record->request_no, 'number' => $number];
            }
            Log::notice('Purchase request annual number width corrected', ['changes' => $changes, 'sequence_digits' => 5]);

            return $changes;
        }, 5);
    }

    /** Explicit maintenance correction; ordinary CRUD cannot renumber issued requests. */
    public function correctLegacyNumber(int $id, string $expectedLegacy): array
    {
        if (! preg_match('/^PR-(\d{1,6})$/', $expectedLegacy, $match) || (int) $match[1] < 1 || (int) $match[1] > 99999) {
            throw new \DomainException('A valid original legacy reference is required.');
        }

        return DB::transaction(function () use ($id, $expectedLegacy, $match) {
            $initial = DB::table('purchase_requests')->where('id', $id)->first();
            if (! $initial) {
                throw new \DomainException('Purchase request not found.');
            }
            $year = (int) substr($initial->request_date, 0, 4);
            if ($year < 1000 || $year > 9999) {
                throw new \DomainException('The request date has no valid numbering year.');
            }
            DB::table('purchase_request_sequences')->insertOrIgnore(['year' => $year, 'last_number' => 0]);
            $sequence = DB::table('purchase_request_sequences')->where('year', $year)->lockForUpdate()->first();
            $record = DB::table('purchase_requests')->where('id', $id)->lockForUpdate()->first();
            $number = sprintf('PR-%04d%05d', $year, (int) $match[1]);
            if ($record->request_no === $number && $record->legacy_request_no === $expectedLegacy) {
                return ['id' => $id, 'previous' => $expectedLegacy, 'number' => $number, 'changed' => false];
            }
            if ($record->request_no !== $expectedLegacy || $record->legacy_request_no !== null || $record->request_date !== $initial->request_date) {
                throw new \DomainException('The original reference or date has changed. No correction was performed.');
            }
            if (DB::table('purchase_requests')->where('id', '!=', $id)->where(function ($q) use ($number, $expectedLegacy) {
                $q->whereIn('request_no', [$number, $expectedLegacy])->orWhereIn('legacy_request_no', [$number, $expectedLegacy]);
            })->exists()) {
                throw new \DomainException('The corrected number conflicts with another historical reference.');
            }
            DB::table('purchase_requests')->where('id', $id)->update(['request_no' => $number, 'legacy_request_no' => $expectedLegacy]);
            DB::table('purchase_request_sequences')->where('year', $year)->update(['last_number' => max((int) $sequence->last_number, (int) $match[1])]);
            Log::notice('Controlled purchase request reference correction', ['id' => $id, 'previous' => $expectedLegacy, 'number' => $number, 'legacy_alias_retained' => true]);

            return ['id' => $id, 'previous' => $expectedLegacy, 'number' => $number, 'changed' => true];
        }, 5);
    }

    /** The request-date calendar year owns the sequence, independently of fiscal years. */
    public function next(int $year): string
    {
        if ($year < 1000 || $year > 9999 || DB::transactionLevel() === 0) {
            throw new \DomainException('Request numbering requires a valid calendar year and an active transaction.');
        }

        DB::table('purchase_request_sequences')->insertOrIgnore(['year' => $year, 'last_number' => 0]);
        $sequence = DB::table('purchase_request_sequences')->where('year', $year)->lockForUpdate()->first();
        $number = (int) $sequence->last_number;
        do {
            if (++$number > 99999) {
                throw new \DomainException('The annual purchase request sequence is exhausted.');
            }
            $value = sprintf('PR-%04d%05d', $year, $number);
        } while (DB::table('purchase_requests')->whereIn('request_no', [$value, sprintf('PR-%04d%06d', $year, $number)])->exists());
        DB::table('purchase_request_sequences')->where('year', $year)->update(['last_number' => $number]);

        return $value;
    }

    /** Run only during the controlled migration, before enabling the new allocator. */
    public function migrateLegacyDrafts(): array
    {
        return DB::transaction(function () {
            $records = DB::table('purchase_requests')->orderBy('id')->lockForUpdate()->get();
            $highWater = [];
            foreach ($records as $record) {
                if (preg_match('/^PR-(\d{4})(\d{5,6})$/', $record->request_no, $match)) {
                    $year = (int) $match[1];
                    $value = (int) $match[2];
                } elseif (preg_match('/^PR-(\d{1,6})$/', $record->request_no, $match)) {
                    $year = (int) substr($record->request_date, 0, 4);
                    $value = (int) $match[1];
                } else {
                    continue;
                }
                $highWater[$year] = max($highWater[$year] ?? 0, $value);
            }
            foreach ($highWater as $year => $value) {
                DB::table('purchase_request_sequences')->insertOrIgnore(['year' => $year, 'last_number' => 0]);
                $current = DB::table('purchase_request_sequences')->where('year', $year)->lockForUpdate()->first();
                DB::table('purchase_request_sequences')->where('year', $year)->update(['last_number' => max($value, $current->last_number)]);
            }
            $changed = [];
            $retained = [];
            foreach ($records as $record) {
                if (! preg_match('/^PR-(\d{1,6})$/', $record->request_no, $match)) {
                    continue;
                }
                // Submitted and reviewed documents may already have external copies. Never rewrite them.
                if ($record->status !== 'draft' || $record->submitted_at || $record->approved_at || $record->rejected_at || $record->cancelled_at || $record->approved_by || $record->rejected_by || $record->cancelled_by) {
                    $retained[] = $record->request_no;

                    continue;
                }
                $year = (int) substr($record->request_date, 0, 4);
                $number = sprintf('PR-%04d%05d', $year, (int) $match[1]);
                if ((int) $match[1] === 0 || DB::table('purchase_requests')->where('request_no', $number)->exists()) {
                    $number = $this->next($year);
                }
                DB::table('purchase_requests')->where('id', $record->id)->update(['request_no' => $number]);
                $changed[] = ['id' => $record->id, 'previous' => $record->request_no, 'number' => $number];
            }
            Log::info('Purchase request annual numbering correction', ['changed' => $changed, 'retained_issued' => $retained]);

            return ['changed' => $changed, 'retained_issued' => $retained];
        }, 5);
    }
}
