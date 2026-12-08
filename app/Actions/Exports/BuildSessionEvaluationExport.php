<?php

namespace App\Actions\Exports;

use App\Actions\Aaa\CalculatePartTypeEvaluations;
use App\Actions\Aaa\CalculateSessionAgreement;
use App\Actions\Aaa\CalculateSessionEvaluation;
use App\Exports\SessionEvaluationExport;
use App\Models\InspectionSession;

/**
 * Builds the spreadsheet representation of the evaluation endpoint for one
 * completed session. Shared by the queue job and the download fallback.
 */
class BuildSessionEvaluationExport
{
    public function __construct(
        private readonly CalculateSessionEvaluation $calculateEvaluation,
        private readonly CalculateSessionAgreement $calculateAgreement,
        private readonly CalculatePartTypeEvaluations $calculatePartTypes,
    ) {}

    public function handle(InspectionSession $session): SessionEvaluationExport
    {
        $evaluations = $this->calculateEvaluation->handle($session);

        return new SessionEvaluationExport(
            $session,
            $evaluations,
            $this->calculateAgreement->handle($session),
            $this->calculatePartTypes->handle($session, $evaluations),
        );
    }
}
