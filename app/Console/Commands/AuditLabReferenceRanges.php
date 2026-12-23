<?php

namespace App\Console\Commands;

use App\Models\LabReferenceRange;
use App\Services\Laboratory\ReferenceRangeAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class AuditLabReferenceRanges extends Command
{
    protected $signature = 'lab:reference-ranges-audit {--repair : Deactivate contentless drafts and fill only blank administrative notes} {--json : Output the audit as JSON}';
    protected $description = 'Audit laboratory reference definitions without inferring clinical intervals or approval';

    public function handle(ReferenceRangeAudit $audit): int
    {
        try {
            $before = $audit->snapshot();
            $result = ['before' => $before, 'changed' => 0];
            if ($this->option('repair')) {
                // Persist the pre-correction audit and original master data before changing any row.
                $path = storage_path('app/lab-reference-ranges-before-'.now()->format('Ymd-His').'-'.\Illuminate\Support\Str::uuid().'.json');
                $written = file_put_contents($path, json_encode(['audit' => $before, 'original_records' => LabReferenceRange::orderBy('id')->get()->toArray()], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
                if ($written === false) throw new \RuntimeException('Unable to preserve the pre-correction audit.');
                if (!$this->option('json')) $this->table(['Audit category', 'Before corrections'], collect($before['summary'])->map(fn ($count, $key) => [$key, $count])->values()->all());
                $result['corrections'] = $audit->correctIncompleteDrafts();
                $result['changed'] = $result['corrections']['changed'];
                $result['after'] = $audit->snapshot();
                $result['backup'] = $path;
            }
            if ($this->option('json')) $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            else {
                if (!$this->option('repair')) $this->table(['Audit category', 'Count'], collect($before['summary'])->map(fn ($count, $key) => [$key, $count])->values()->all());
                $this->info('Records changed: '.$result['changed']);
                $this->comment('Active definitions must satisfy clinical content, method, applicability and conflict checks.');
            }
            return self::SUCCESS;
        } catch (Throwable $error) {
            Log::error('Lab reference-range audit failed', ['exception' => $error]);
            $this->error('Unable to audit reference definitions. No clinical approval has been granted. Check database access and the application log.');
            return self::FAILURE;
        }
    }
}
