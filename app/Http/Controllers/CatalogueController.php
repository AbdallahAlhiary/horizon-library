<?php

namespace App\Http\Controllers;

use App\Domain\Catalogue\Shelf;
use App\Enums\CopyStatus;
use App\Enums\HoldStatus;
use App\Http\Presenters\Present;
use App\Models\Hold;
use App\Models\Loan;
use App\Models\Subject;
use App\Models\Title;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CatalogueController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'subject' => ['nullable', 'integer'],
            'available' => ['nullable', 'boolean'],
            'view' => ['nullable', 'in:covers,shelf'],
        ]);
        $shelf = ($filters['view'] ?? 'covers') === 'shelf';

        $titles = Title::query()
            ->with(['authors', 'subjects', 'copies:id,title_id,status'])
            ->withCount(['holds as waiting_holds_count' => fn (Builder $q) => $q->where('status', HoldStatus::Waiting)])
            ->search($filters['q'] ?? null)
            ->when($filters['subject'] ?? null, fn (Builder $q, $id) => $q->whereHas('subjects', fn (Builder $s) => $s->where('subjects.id', $id)))
            ->when($filters['available'] ?? false, fn (Builder $q) => $q->whereHas('copies', fn (Builder $c) => $c->where('status', CopyStatus::Available)))
            // The shelf view stands books in call number order, as they are in the building.
            ->when($shelf, fn (Builder $q) => $q->reorder()->orderByRaw('call_number nulls last'))
            ->when(blank($filters['q'] ?? null), fn (Builder $q) => $q->orderBy('title'))
            ->paginate($shelf ? 120 : 24)
            ->withQueryString()
            ->through(fn (Title $title) => Present::titleSummary($title));

        return Inertia::render('catalogue/index', [
            'titles' => $titles,
            'filters' => [
                'q' => $filters['q'] ?? '',
                'subject' => isset($filters['subject']) ? (int) $filters['subject'] : null,
                'available' => (bool) ($filters['available'] ?? false),
                'view' => $shelf ? 'shelf' : 'covers',
            ],
            'subjects' => Subject::query()->whereHas('titles')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Request $request, Title $title): Response
    {
        $user = $request->user();
        $staff = $user->isStaff();
        $title->load(['authors', 'subjects', 'copies' => fn ($q) => $q->orderBy('barcode'), 'copies.openLoan.member']);
        $title->loadCount(['holds as waiting_holds_count' => fn (Builder $q) => $q->where('status', HoldStatus::Waiting)]);

        $mine = null;
        if ($user->isMember()) {
            $loan = Loan::query()->open()->where('member_id', $user->id)
                ->whereHas('copy', fn (Builder $q) => $q->where('title_id', $title->id))->first();
            $hold = Hold::query()->open()->where('member_id', $user->id)->where('title_id', $title->id)->with(['title.authors', 'member', 'copy'])->first();
            $mine = [
                'loan' => $loan ? ['id' => $loan->id, 'due_on' => $loan->due_on->toDateString()] : null,
                'hold' => $hold ? Present::hold($hold) : null,
            ];
        }

        return Inertia::render('catalogue/show', [
            'title' => [
                ...Present::titleSummary($title),
                'isbn13' => $title->isbn13,
                'edition' => $title->edition,
                'language' => $title->language,
                'summary' => $title->summary,
                'copies' => $title->copies->map(fn ($c) => Present::copy($c, $staff))->all(),
            ],
            'mine' => $mine,
            'neighbours' => Shelf::around($title),
            'queue' => $staff
                ? Hold::query()->open()->where('title_id', $title->id)->with(['title.authors', 'member', 'copy'])
                    ->orderByRaw("status = 'ready' desc")->orderBy('placed_at')->orderBy('id')->get()
                    ->map(fn (Hold $h) => Present::hold($h))->all()
                : null,
            'manualStatuses' => $staff ? array_map(fn (CopyStatus $s) => ['value' => $s->value, 'label' => $s->label()], CopyStatus::manual()) : null,
        ]);
    }
}
