<?php

namespace App\Http\Controllers;

use App\Enums\CopyStatus;
use App\Http\Presenters\MemberRecord;
use App\Models\Title;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Quick search (Ctrl+K). Members find titles; only staff also find people. */
class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $input = $request->validate(['q' => ['nullable', 'string', 'max:120']]);
        $terms = trim($input['q'] ?? '');

        if ($terms === '') {
            return response()->json(['titles' => [], 'members' => []]);
        }

        return response()->json([
            'titles' => Title::query()->with('authors')
                ->withCount(['copies as available_count' => fn (Builder $q) => $q->where('status', CopyStatus::Available)])
                ->search($terms)->limit(6)->get()
                ->map(fn (Title $title) => [
                    'id' => $title->id,
                    'title' => $title->title,
                    'authors' => $title->authors->pluck('name')->all(),
                    'available' => (int) $title->getAttribute('available_count'),
                ])->all(),
            'members' => $request->user()->isStaff() ? MemberRecord::search($terms, 5) : [],
        ]);
    }
}
