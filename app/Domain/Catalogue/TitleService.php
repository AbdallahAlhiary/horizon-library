<?php

namespace App\Domain\Catalogue;

use App\Domain\AuditLog;
use App\Domain\Guard;
use App\Domain\RuleViolation;
use App\Domain\Transactions;
use App\Models\Author;
use App\Models\Subject;
use App\Models\Title;
use App\Models\User;
use Illuminate\Database\QueryException;

/** Catalogue records: a title with its authors (in credit order) and subjects. */
final class TitleService
{
    public function __construct(private readonly AuditLog $audit) {}

    /**
     * @param  array<string, mixed>  $attributes  isbn13, title, subtitle, edition, publisher, published_year, call_number, language, summary
     * @param  list<string>  $authors  display names in credit order
     * @param  list<string>  $subjects
     */
    public function create(User $staff, array $attributes, array $authors, array $subjects = []): Title
    {
        Guard::staff($staff);

        return $this->guardIsbn(fn () => Transactions::run(function () use ($staff, $attributes, $authors, $subjects) {
            $title = Title::query()->create($this->clean($attributes));
            $this->syncPeople($title, $authors, $subjects);
            $this->audit->record($staff, 'title.created', $title, ['isbn13' => $title->isbn13]);

            return $title;
        }));
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $authors
     * @param  list<string>  $subjects
     */
    public function update(User $staff, Title $title, array $attributes, array $authors, array $subjects = []): Title
    {
        Guard::staff($staff);

        return $this->guardIsbn(fn () => Transactions::run(function () use ($staff, $title, $attributes, $authors, $subjects) {
            $title = Title::query()->lockForUpdate()->findOrFail($title->id);
            $title->fill($this->clean($attributes));
            $changed = array_keys($title->getDirty());
            $title->save();
            $this->syncPeople($title, $authors, $subjects);
            $this->audit->record($staff, 'title.updated', $title, ['fields' => $changed]);

            return $title;
        }));
    }

    /** "Ursula K. Le Guin" sorts as "le guin, ursula k."; a name with a comma is taken as already inverted. */
    public static function sortName(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        if (str_contains($name, ',')) {
            return mb_strtolower($name);
        }
        $parts = explode(' ', $name);
        if (count($parts) === 1) {
            return mb_strtolower($name);
        }
        $last = array_pop($parts);
        $particles = ['le', 'la', 'de', 'van', 'von', 'der', 'du', 'al', 'el', 'bin', 'ibn'];
        while ($parts !== [] && in_array(mb_strtolower(end($parts)), $particles, true)) {
            $last = array_pop($parts).' '.$last;
        }

        return mb_strtolower($last.', '.implode(' ', $parts));
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function clean(array $attributes): array
    {
        $allowed = ['isbn13', 'title', 'subtitle', 'edition', 'publisher', 'published_year', 'call_number', 'language', 'summary'];
        $clean = array_intersect_key($attributes, array_flip($allowed));
        if (isset($clean['isbn13'])) {
            $clean['isbn13'] = preg_replace('/[^0-9]/', '', (string) $clean['isbn13']) ?: null;
            if ($clean['isbn13'] !== null && ! self::validIsbn13($clean['isbn13'])) {
                throw new RuleViolation('isbn', 'That ISBN-13 is not valid (the check digit does not match).');
            }
        }

        return array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $clean);
    }

    public static function validIsbn13(string $isbn): bool
    {
        if (! preg_match('/^97[89][0-9]{10}$/', $isbn)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $isbn[$i] * ($i % 2 === 0 ? 1 : 3);
        }

        return (10 - $sum % 10) % 10 === (int) $isbn[12];
    }

    /**
     * @param  list<string>  $authors
     * @param  list<string>  $subjects
     */
    private function syncPeople(Title $title, array $authors, array $subjects): void
    {
        $authors = array_values(array_unique(array_filter(array_map('trim', $authors))));
        if ($authors === []) {
            throw new RuleViolation('authors', 'Add at least one author or editor.');
        }
        $sync = [];
        foreach ($authors as $i => $name) {
            $author = Author::query()->firstOrCreate(['name' => $name, 'sort_name' => self::sortName($name)]);
            $sync[$author->id] = ['position' => $i + 1];
        }
        // Clear first so positions can be reordered without tripping the unique (title, position) key.
        $title->authors()->detach();
        $title->authors()->attach($sync);

        $subjectIds = collect($subjects)->map(fn (string $s) => trim($s))->filter()->unique()
            ->map(fn (string $s) => Subject::query()->firstOrCreate(['name' => $s])->id);
        $title->subjects()->sync($subjectIds->all());
    }

    /** @param  \Closure(): Title  $work */
    private function guardIsbn(\Closure $work): Title
    {
        try {
            return $work();
        } catch (QueryException $e) {
            if (Transactions::violates($e, 'titles_isbn13_key')) {
                throw new RuleViolation('isbn_taken', 'Another title already has this ISBN.');
            }
            throw $e;
        }
    }
}
