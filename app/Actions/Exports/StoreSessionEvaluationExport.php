<?php

namespace App\Actions\Exports;

use App\Enums\ExportFormat;
use App\Enums\ExportStatus;
use App\Models\ReportExport;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel;

/**
 * Writes the evaluation file for a report export and marks the record ready.
 *
 * The queue job and the download request both call this action. A web service
 * and its queue worker may run on separate filesystems, so a completed export
 * whose file is missing is rebuilt on the service that serves the download.
 */
class StoreSessionEvaluationExport
{
    public function __construct(
        private readonly BuildSessionEvaluationExport $build,
        private readonly Excel $excel,
    ) {}

    public function handle(ReportExport $export): ReportExport
    {
        $session = $export->session()->firstOrFail();

        $extension = $export->format->value;
        $fileName = $export->file_name
            ?? sprintf('aaa-evaluation-%s.%s', Str::slug($session->token), $extension);

        $path = $export->file_path ?? sprintf(
            '%s/%s-%s.%s',
            rtrim((string) config('aaa.exports.directory'), '/'),
            Str::slug($session->token),
            $export->uuid,
            $extension,
        );

        $this->excel->store(
            $this->build->handle($session),
            $path,
            config('aaa.exports.disk'),
            $export->format === ExportFormat::Xlsx ? Excel::XLSX : Excel::CSV,
        );

        $export->update([
            'status' => ExportStatus::Completed,
            'file_path' => $path,
            'file_name' => $fileName,
            'error' => null,
            'completed_at' => now(),
        ]);

        return $export;
    }
}
