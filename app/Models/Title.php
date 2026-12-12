<?php

namespace App\Models;

use App\Enums\CopyStatus;
use App\Enums\HoldStatus;
use Carbon\CarbonImmutable;
use Database\Factories\TitleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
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
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read int|null $waiting_holds_count
 */
class Title extends Model
{
    /** @use HasFactory<TitleFactory> */
    use HasFactory;

    protected $guarded = ['id', 'search'];

    protected $hidden = ['search'];

    protected function casts(): array
    {
        return ['published_year' => 'integer'];
    }

    /** @return BelongsToMany<Author, $this> */
    public function authors(): BelongsToMany
    {
        return $this->belongsToMany(Author::class)->withPivot('position')->orderByPivot('position');
    }

    /** @return BelongsToMany<Subject, $this> */
    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class);
    }

    /** @return HasMany<Copy, $this> */
    public function copies(): HasMany
    {
        return $this->hasMany(Copy::class);
    }

    /** @return HasMany<Hold, $this> */
    public function holds(): HasMany
    {
        return $this->hasMany(Hold::class);
    }

    /** @return HasMany<Hold, $this> */
    public function waitingHolds(): HasMany
    {
        return $this->holds()->where('status', HoldStatus::Waiting)->orderBy('placed_at')->orderBy('id');
    }

    /** @return HasMany<Copy, $this> */
    public function availableCopies(): HasMany
    {
        return $this->copies()->where('status', CopyStatus::Available);
    }

    /**
     * Full-text search over title, authors, ISBN, publisher and subjects.
     * Every word must match; the last word may be a prefix ("databa" finds "database").
     *
     * @param  Builder<Title>  $query
     * @return Builder<Title>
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
