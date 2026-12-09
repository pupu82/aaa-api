<?php

namespace App\Actions\Sessions;

use App\Actions\Activity\LogActivity;
use App\Enums\ActivityAction;
use App\Enums\SessionStatus;
use App\Models\InspectionSession;
use App\Models\Sample;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CreateInspectionSession
{
    private const MAX_TOKEN_ATTEMPTS = 5;

    public function __construct(
        private GenerateSessionToken $generateToken,
        private LogActivity $logActivity,
        private SnapshotSessionSamples $snapshotSamples,
    ) {}

    /**
     * Create a draft session, snapshot the selected samples and register the
     * selected inspectors.
     *
     * @param  array{
     *     team_id: int,
     *     part_type_id?: int,
     *     part_type_ids?: array<int, int>,
     *     session_date: string,
     *     response_time_limit_ms?: int,
     *     sample_ids: array<int, int>,
     *     participant_ids: array<int, string>
     * }  $attributes
     */
    public function handle(User $actor, array $attributes): InspectionSession
    {
        for ($attempt = 1; $attempt <= self::MAX_TOKEN_ATTEMPTS; $attempt++) {
            try {
                return DB::transaction(fn (): InspectionSession => $this->create($actor, $attributes));
            } catch (UniqueConstraintViolationException $exception) {
                // The only unique value generated here is the token. Try the
                // next number; anything else is a programming error.
                if (! str_contains($exception->getMessage(), 'token')) {
                    throw $exception;
                }
            }
        }

        throw new RuntimeException('Could not generate a unique session token.');
    }

    /**
     * @param  array{
     *     team_id: int,
     *     part_type_id?: int,
     *     part_type_ids?: array<int, int>,
     *     session_date: string,
     *     response_time_limit_ms?: int,
     *     sample_ids: array<int, int>,
     *     participant_ids: array<int, string>
     * }  $attributes
     */
    private function create(User $actor, array $attributes): InspectionSession
    {
        $team = Team::query()->findOrFail($attributes['team_id']);

        $participants = User::query()
            ->whereIn('uuid', $attributes['participant_ids'])
            ->get()
            ->keyBy('uuid');

        // Determine primary part type: use explicit part_type_id or first from part_type_ids
        $primaryPartTypeId = $attributes['part_type_id']
            ?? ($attributes['part_type_ids'][0] ?? null);

        $session = new InspectionSession;
        $session->fill([
            'token' => $this->generateToken->handle(Carbon::parse($attributes['session_date'])->year),
            'plant_id' => $team->plant_id,
            'team_id' => $team->id,
            'part_type_id' => $primaryPartTypeId,
            'session_date' => $attributes['session_date'],
            'response_time_limit_ms' => $attributes['response_time_limit_ms']
                ?? config('aaa.inspection.response_time_limit_ms'),
        ]);

        $session->status = SessionStatus::Draft;
        $session->created_by = $actor->id;
        $session->save();

        $this->snapshotSamples->handle($session, $attributes['sample_ids']);

        // Sync all part types of selected samples when part_type_ids is not
        // explicitly provided; otherwise sync the requested part types. The
        // immutable primary part type is always part of the pivot.
        $partTypeIds = $attributes['part_type_ids'] ?? Sample::query()
            ->whereIn('id', $attributes['sample_ids'])
            ->pluck('part_type_id')
            ->unique()
            ->values()
            ->all();

        $partTypeIds = array_filter(
            array_unique(array_map('intval', [$primaryPartTypeId, ...$partTypeIds])),
        );

        if ($partTypeIds !== []) {
            $session->partTypes()->sync($partTypeIds);
        }

        foreach ($attributes['participant_ids'] as $uuid) {
            $session->participants()->create([
                'user_id' => $participants->get($uuid)->id,
            ]);
        }

        $this->logActivity->handle(
            ActivityAction::SessionCreated,
            $actor,
            'session',
            $session->uuid,
            [
                'session_date' => $session->session_date->toDateString(),
                'samples_count' => count($attributes['sample_ids']),
                'participants_count' => count($attributes['participant_ids']),
            ],
        );

        return $session;
    }
}
