<?php

namespace App\Jobs;

use App\Actions\Exports\StoreSessionEvaluationExport;
use App\Enums\ExportStatus;
use App\Models\ReportExport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class GenerateSessionEvaluationExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly ReportExport $export) {}

    public function handle(StoreSessionEvaluationExport $store): void
    {
        if ($this->export->status === ExportStatus::Completed) {
            return;
        }

        $this->export->update(['status' => ExportStatus::Processing]);

        try {
            $store->handle($this->export);
        } catch (Throwable $exception) {
            report($exception);

            $this->export->update([
                'status' => ExportStatus::Failed,
                'error' => 'The report could not be generated.',
            ]);
        }
    }
}
