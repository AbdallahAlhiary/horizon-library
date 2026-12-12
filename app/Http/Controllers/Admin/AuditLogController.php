<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Presenters\AuditNames;
use App\Models\AuditEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $filters = $request->validate([
            'area' => ['nullable', 'string', 'regex:/^[a-z_]+$/', 'max:30'],
        ]);
        $area = $filters['area'] ?? null;

        $areas = AuditEvent::query()->selectRaw("distinct split_part(action, '.', 1) as area")->orderBy('area')->pluck('area');

        $events = AuditEvent::query()->with('actor')
            ->when($area, fn (Builder $q, string $a) => $q->where('action', 'like', $a.'.%'))
            ->latest('occurred_at')->latest('id')->paginate(40)->withQueryString();
        $names = new AuditNames(collect($events->items()));

        return Inertia::render('admin/audit', [
            'events' => $events->through(fn (AuditEvent $e) => $names->present($e)),
            'areas' => $areas,
            'filters' => ['area' => $area],
        ]);
    }
}
