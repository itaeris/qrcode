<?php

namespace App\Http\Controllers;

use App\Models\QrLink;
use App\Models\QrScan;
use App\Models\User;
use App\Qr\Catalog;
use App\Qr\Visitor;
use App\Services\QrPublisher;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class GeneratorController extends Controller
{
    public function index(QrPublisher $publisher): Response
    {
        $userId = (int) auth()->id();
        $projects = QrLink::query()
            ->visibleTo($userId)
            ->with(['shares.user'])
            ->latest()
            ->get()
            ->map(function (QrLink $link) use ($publisher, $userId): array {
                try {
                    $svg = $publisher->svgFor($link);
                } catch (\Throwable) {
                    $svg = null;
                }

                $access = $link->accessFor($userId);

                return [
                    'code' => $link->code,
                    'title' => $link->title,
                    'type' => $link->type,
                    'type_label' => Catalog::find($link->type)['label'] ?? $link->type,
                    'scans' => $link->scans,
                    'url' => route('qr.show', $link->code),
                    'created_at' => $link->created_at?->toIso8601String(),
                    'svg' => $svg,
                    'background' => $link->style['bg'] ?? '#ffffff',
                    'access' => $access,
                    'shares' => $access === 'owner' ? $link->shareList() : [],
                ];
            })
            ->values();

        return Inertia::render('Projects', [
            'projects' => $projects,
            'accounts' => User::query()
                ->whereKeyNot($userId)
                ->orderBy('name')
                ->get(['id', 'name', 'email'])
                ->map(fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ])
                ->all(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Generate', [
            'types' => Catalog::all(),
            'editingCode' => null,
        ]);
    }

    public function edit(string $code): Response
    {
        abort_unless(
            QrLink::query()->editableBy((int) auth()->id())->where('code', $code)->exists(),
            404,
        );

        return Inertia::render('Generate', [
            'types' => Catalog::all(),
            'editingCode' => $code,
        ]);
    }

    public function manage(Request $request, string $code): Response
    {
        $userId = (int) auth()->id();
        $link = QrLink::query()->visibleTo($userId)->where('code', $code)->firstOrFail();
        [$from, $until] = $this->range($request);

        $inRange = $link->scansLog()->whereBetween('created_at', [$from, $until]);
        $total = (clone $inRange)->count();
        $perPage = 8;
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($lastPage, max(1, (int) $request->input('page', 1)));

        $byDay = (clone $inRange)
            ->toBase()
            ->selectRaw('date(created_at) as day, count(*) as aggregate')
            ->groupByRaw('date(created_at)')
            ->pluck('aggregate', 'day');

        $days = [];
        $cursor = $from->copy()->startOfDay();
        $end = $until->copy()->startOfDay();

        while ($cursor->lte($end)) {
            $key = $cursor->toDateString();
            $days[] = [
                'date' => $key,
                'label' => $cursor->locale('en')->isoFormat('D MMM'),
                'count' => (int) ($byDay[$key] ?? 0),
            ];
            $cursor->addDay();
        }

        $places = [];

        foreach ((clone $inRange)->toBase()->selectRaw('city, region, country, count(*) as aggregate')->groupBy('city', 'region', 'country')->get() as $row) {
            $name = $this->placeName($row->city, $row->region, $row->country);
            $places[$name] = ($places[$name] ?? 0) + (int) $row->aggregate;
        }

        arsort($places);
        $places = collect($places)->map(fn (int $count, string $name): array => [
            'name' => $name,
            'count' => $count,
        ])->values()->all();

        $devices = (clone $inRange)
            ->toBase()
            ->selectRaw("case when device is null or device = '' then 'Unknown' else device end as name, count(*) as aggregate")
            ->groupByRaw("case when device is null or device = '' then 'Unknown' else device end")
            ->orderByDesc('aggregate')
            ->get()
            ->map(fn (object $row): array => [
                'name' => (string) $row->name,
                'count' => (int) $row->aggregate,
            ])
            ->all();

        $scans = (clone $inRange)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->forPage($page, $perPage)
            ->get();

        return Inertia::render('Manage', [
            'qr' => [
                'code' => $link->code,
                'title' => $link->title,
                'type_label' => Catalog::find($link->type)['label'] ?? $link->type,
                'scans' => $link->scans,
                'edit_url' => route('qr.edit', $link->code),
                'can_edit' => $link->accessFor($userId) !== 'view',
            ],
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $until->toDateString(),
            ],
            'total' => $total,
            'days' => $days,
            'places' => $places,
            'devices' => $devices,
            'pagination' => [
                'current' => $page,
                'last' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
            ],
            'scans' => $scans->map(fn (QrScan $scan): array => [
                'at' => $scan->created_at?->toIso8601String(),
                'device' => $scan->device ?: Visitor::device($scan->user_agent),
                'location' => $this->location($scan),
            ])->values()->all(),
        ]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function range(Request $request): array
    {
        $from = $this->day($request->string('from')->toString()) ?? now()->subDays(29)->startOfDay();
        $until = $this->day($request->string('to')->toString()) ?? now()->startOfDay();

        if ($until->lt($from)) {
            [$from, $until] = [$until->copy(), $from->copy()];
        }

        if ($from->diffInDays($until) > 92) {
            $from = $until->copy()->subDays(92);
        }

        return [$from->startOfDay(), $until->endOfDay()];
    }

    private function day(string $value): ?Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function location(QrScan $scan): string
    {
        return $this->placeName($scan->city, $scan->region, $scan->country);
    }

    private function placeName(?string $city, ?string $region, ?string $country): string
    {
        $parts = array_values(array_filter([$city, $region, $country]));

        return $parts === [] ? 'Unknown' : implode(', ', $parts);
    }
}
