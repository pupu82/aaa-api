<?php

namespace App\Http\Controllers;

use App\Actions\MasterData\CreateLine;
use App\Actions\MasterData\DeleteLine;
use App\Actions\MasterData\UpdateLine;
use App\Http\Requests\IndexLineRequest;
use App\Http\Requests\StoreLineRequest;
use App\Http\Requests\UpdateLineRequest;
use App\Http\Resources\LineResource;
use App\Models\Line;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class LineController extends Controller
{
    public function index(IndexLineRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $lines = Line::query()
            ->with('plant')
            ->when(isset($filters['plant_id']), fn ($query) => $query
                ->whereIn('plant_id', $filters['plant_id']))
            ->when(isset($filters['search']), function ($query) use ($filters): void {
                $query->where(function ($query) use ($filters): void {
                    foreach ($filters['search'] as $term) {
                        $pattern = '%'.Str::lower($term).'%';

                        $query->orWhereRaw('LOWER(code) LIKE ?', [$pattern])
                            ->orWhereRaw('LOWER(name) LIKE ?', [$pattern]);
                    }
                });
            })
            ->when(isset($filters['code']), fn ($query) => $query->whereIn('code', $filters['code']))
            ->when(array_key_exists('is_active', $filters), fn ($query) => $query
                ->where('is_active', $request->boolean('is_active')))
            ->orderBy('code')
            ->paginate(50);

        return LineResource::collection($lines);
    }

    public function store(StoreLineRequest $request, CreateLine $createLine): JsonResponse
    {
        $line = $createLine->handle($request->validated());

        return (new LineResource($line->load('plant')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Line $line): LineResource
    {
        return new LineResource($line->loadMissing('plant'));
    }

    public function update(UpdateLineRequest $request, Line $line, UpdateLine $updateLine): LineResource
    {
        return new LineResource($updateLine->handle($line, $request->validated())->load('plant'));
    }

    public function destroy(Line $line, DeleteLine $deleteLine): Response
    {
        $deleteLine->handle($line);

        return response()->noContent();
    }
}
