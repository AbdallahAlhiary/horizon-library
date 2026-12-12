<?php

namespace App\Models;

use App\Enums\CopyStatus;
use App\Enums\HoldStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A bibliographic record. Physical items are {@see Copy} rows.
 *
 * @property int $id
 * @property string|null $isbn13
 * @property string $title
 * @property string|null $subtitle
 * @property string|null $edition
 * @property string|null $publisher
 * @property int|null $published_year
 * @property string|null $call_number
 * @property string $language
 * @property string|null $summary
 */
class Title extends Model
{
    use HasFactory;

    protected $guarded = ['id', 'search'];

    protected $hidden = ['search'];

    protected function casts(): array
    {
        return ['published_year' => 'integer'];
    }

    public function authors(): BelongsToMany
    {
        return $this->belongsToMany(Author::class)->withPivot('position')->orderByPivot('position');
    }

    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class);
    }

    public function copies(): HasMany
    {
        return $this->hasMany(Copy::class);
    }

    public function holds(): HasMany
    {
        return $this->hasMany(Hold::class);
    }

    public function waitingHolds(): HasMany
    {
        return $this->holds()->where('status', HoldStatus::Waiting)->orderBy('placed_at')->orderBy('id');
    }

    public function availableCopies(): HasMany
    {
        return $this->copies()->where('status', CopyStatus::Available);
    }

    /**
     * Full-text search over title, authors, ISBN, publisher and subjects.
     * Every word must match; the last word may be a prefix ("databa" finds "database").
     */
    public function scopeSearch(Builder $query, ?string $terms): Builder
    {
        $words = preg_split('/[^\pL\pN]+/u', mb_strtolower((string) $terms), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return $query;
        }

        $tsquery = implode(' & ', array_map(fn (string $word) => $word.':*', $words));

        return $query
            ->whereRaw("search @@ to_tsquery('simple', ?)", [$tsquery])
            ->orderByRaw("ts_rank(search, to_tsquery('simple', ?)) DESC", [$tsquery]);
    }
}
