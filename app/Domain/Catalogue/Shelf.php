<?php

namespace App\Domain\Catalogue;

use App\Enums\CopyStatus;
use App\Models\Title;
use Illuminate\Database\Eloquent\Builder;

/**
 * The collection in call number order, the way it stands in the building.
 * Only what is printed on a spine, plus whether the book is there.
 */
final class Shelf
{
    /** @return list<array{id: int, title: string, call_number: string, in: bool}> */
    public static function spines(int $limit): array
    {
        return self::present(self::inOrder()->limit($limit));
    }

    /**
     * The books standing on either side of a title, the title included.
     *
     * @return list<array{id: int, title: string, call_number: string, in: bool}>
     */
    public static function around(Title $title, int $each = 7): array
    {
        if ($title->call_number === null) {
            return [];
        }
        $here = [$title->call_number, $title->id];
        $before = self::present(self::query()->whereRaw('(call_number, id) < (?, ?)', $here)
            ->orderByDesc('call_number')->orderByDesc('id')->limit($each));
        $from = self::present(self::inOrder()->whereRaw('(call_number, id) >= (?, ?)', $here)->limit($each + 1));

        return [...array_reverse($before), ...$from];
    }

    /** @return Builder<Title> */
    private static function query(): Builder
    {
        return Title::query()->whereNotNull('call_number')
            ->withExists(['copies as on_shelf' => fn (Builder $q) => $q->where('status', CopyStatus::Available)]);
    }

    /** @return Builder<Title> */
    private static function inOrder(): Builder
    {
        return self::query()->orderBy('call_number')->orderBy('id');
    }

    /**
     * @param  Builder<Title>  $query
     * @return list<array{id: int, title: string, call_number: string, in: bool}>
     */
    private static function present(Builder $query): array
    {
        return array_values($query->get()->map(fn (Title $t) => [
            'id' => $t->id,
            'title' => $t->title,
            'call_number' => (string) $t->call_number,
            'in' => (bool) $t->getAttribute('on_shelf'),
        ])->all());
    }
}
