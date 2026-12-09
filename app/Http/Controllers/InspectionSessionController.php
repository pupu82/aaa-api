<?php

namespace App\Http\Controllers;

use App\Actions\Sessions\CloseInspectionSession;
use App\Actions\Sessions\CreateInspectionSession;
use App\Actions\Sessions\CurrentSessionSample;
use App\Actions\Sessions\DeleteInspectionSession;
use App\Actions\Sessions\StartInspectionSession;
use App\Actions\Sessions\StartParticipantRun;
use App\Actions\Sessions\UpdateInspectionSession;
use App\Enums\Role;
use App\Http\Requests\IndexInspectionSessionRequest;
use App\Http\Requests\StoreInspectionSessionRequest;
use App\Http\Requests\UpdateInspectionSessionRequest;
use App\Http\Resources\InspectionSessionResource;
use App\Http\Resources\SessionProgressResource;
use App\Models\InspectionResult;
use App\Models\InspectionSession;
use App\Models\SessionParticipant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class InspectionSessionController extends Controller
{
    public function __construct(private readonly CurrentSessionSample $currentSample) {}

    /**
     * List sessions. Admins and managers see all; an inspector sees only the
     * sessions they were registered for.
     */
    public function index(IndexInspectionSessionRequest $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $filters = $request->validated();

        $sessions = InspectionSession::query()
            ->with(['plant', 'team', 'partType', 'partTypes'])
            ->withCount(['sessionSamples', 'participants'])
            ->when(
                $user->role === Role::Inspector,
                fn ($query) => $query->whereHas(
                    'participants',
                    fn ($query) => $query->where('user_id', $user->id),
                ),
            )
            ->when(
                isset($filters['status']),
                fn ($query) => $query->whereIn('status', (array) $filters['status']),
            )
            ->when(
                isset($filters['team_id']),
                fn ($query) => $query->whereIn('team_id', (array) $filters['team_id']),
            )
            ->when(
                isset($filters['plant_id']),
                fn ($query) => $query->whereHas('team', fn ($query) => $query->whereIn('plant_id', (array) $filters['plant_id'])),
            )
            ->when(
                isset($filters['part_type_id']) || isset($filters['part_type_ids']),
                function ($query) use ($filters): void {
                    $ids = array_merge(
                        (array) ($filters['part_type_id'] ?? []),
                        (array) ($filters['part_type_ids'] ?? []),
                    );
                    $ids = array_filter(array_map('intval', $ids));

                    if ($ids !== []) {
                        $query->whereHas(
                            'partTypes',
                            fn ($query) => $query->whereIn('part_types.id', $ids),
                        );
                    }
                },
            )
            ->orderByDesc('session_date')
            ->orderByDesc('id')
            ->paginate(50);

        return InspectionSessionResource::collection($sessions);
    }

    /**
     * Create a draft session with a snapshot of the selected samples and the
     * selected inspectors.
     */
    public function store(StoreInspectionSessionRequest $request, CreateInspectionSession $createSession): JsonResponse
    {
        $session = $createSession->handle($request->user(), $request->validated());

        return (new InspectionSessionResource($this->detail($session)))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Show one session with its samples (answer keys only for admin/manager)
     * and participants.
     */
    public function show(InspectionSession $session): InspectionSessionResource
    {
        return new InspectionSessionResource($this->detail($session));
    }

    /**
     * Edit a draft before it starts. Starting the session freezes everything.
     */
    public function update(
        UpdateInspectionSessionRequest $request,
        InspectionSession $session,
        UpdateInspectionSession $updateSession,
    ): InspectionSessionResource {
        return new InspectionSessionResource(
            $this->detail($updateSession->handle($session, $request->validated(), $request->user())),
        );
    }

    /**
     * Start the real inspection. Samples, participants and the time limit are
     * frozen from this point on.
     */
    public function start(
        Request $request,
        InspectionSession $session,
        StartInspectionSession $startSession,
    ): InspectionSessionResource {
        return new InspectionSessionResource($this->detail($startSession->handle($session, $request->user())));
    }

    /**
     * Start this inspector's run. Their stopwatch starts on the client; the
     * server only records when the run began. Starting twice keeps the first
     * time, so a retry is harmless.
     */
    public function startRun(
        Request $request,
        InspectionSession $session,
        StartParticipantRun $startRun,
    ): SessionProgressResource {
        $participant = $this->participant($session, $request);

        $startRun->handle($participant);

        $session->refresh();
        $participant->setRelation('session', $session);

        return $this->progress($participant);
    }

    /**
     * The sample this inspector must answer next. Answers are strictly
     * sequential, so this is also the only sample they may submit.
     */
    public function currentSample(Request $request, InspectionSession $session): SessionProgressResource
    {
        $participant = $this->participant($session, $request);
        $participant->setRelation('session', $session);

        return $this->progress($participant);
    }

    /**
     * Force-close an in-progress session. Unfinished participants stay
     * unfinished and are not evaluated; no verdict or timeout is invented.
     */
    public function close(
        Request $request,
        InspectionSession $session,
        CloseInspectionSession $closeSession,
    ): InspectionSessionResource {
        return new InspectionSessionResource($this->detail($closeSession->handle($session, $request->user())));
    }

    /**
     * Delete a draft session.
     */
    public function destroy(
        Request $request,
        InspectionSession $session,
        DeleteInspectionSession $deleteSession,
    ): Response {
        $deleteSession->handle($session, $request->user());

        return response()->noContent();
    }

    /**
     * Resolve the inspector's own participant row. The policy already checked
     * membership, so a miss here only happens for a stale request.
     */
    private function participant(InspectionSession $session, Request $request): SessionParticipant
    {
        return $session->participants()
            ->where('user_id', $request->user()->id)
            ->firstOrFail();
    }

    private function progress(
        SessionParticipant $participant,
        ?InspectionResult $result = null,
        ?bool $resultCreated = null,
    ): SessionProgressResource {
        $current = $this->currentSample->handle($participant);

        return new SessionProgressResource(
            $participant,
            $current['sample'],
            $current['total'],
            $participant->results()->count(),
            $result,
            $resultCreated,
        );
    }

    /**
     * Load everything the resource needs without N+1 queries.
     */
    private function detail(InspectionSession $session): InspectionSession
    {
        return $session
            ->load([
                'plant',
                'team',
                'partType',
                'partTypes',
                'sessionSamples' => fn ($query) => $query->orderBy('position')->with('sample'),
                'participants' => fn ($query) => $query->with('user')->withCount('results'),
            ])
            ->loadCount(['sessionSamples', 'participants']);
    }
}
