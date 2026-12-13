<?php

namespace App\Http\Presenters;

use App\Models\AuditEvent;
use App\Models\Copy;
use App\Models\Fine;
use App\Models\Hold;
use App\Models\Loan;
use App\Models\Title;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Puts names on the ids in audit entries (a member's name, a copy's barcode,
 * a book's title) with one query per kind of record, so the log reads as
 * sentences rather than numbers.
 */
final class AuditNames
{
    /** @var array<string, array<int, string>> */
    private array $names = ['users' => [], 'titles' => [], 'copies' => [], 'holds' => [], 'fines' => []];

    /** @var array<int, array{string, string}> book title and member name for each loan */
    private array $loans = [];

    /** @param  Collection<int, AuditEvent>  $events */
    public function __construct(Collection $events)
    {
        $ids = ['users' => [], 'titles' => [], 'copies' => [], 'loans' => [], 'holds' => [], 'fines' => []];
        foreach ($events as $event) {
            if ($event->subject_id !== null && isset($ids[$event->subject_type])) {
                $ids[$event->subject_type][] = $event->subject_id;
            }
            foreach (['member_id' => 'users', 'copy_id' => 'copies', 'title_id' => 'titles'] as $key => $type) {
                if (is_int($event->details[$key] ?? null)) {
                    $ids[$type][] = $event->details[$key];
                }
            }
        }

        $this->names['users'] = User::query()->whereIn('id', $ids['users'])->pluck('name', 'id')->all();
        $this->names['titles'] = Title::query()->whereIn('id', $ids['titles'])->pluck('title', 'id')->all();
        $this->names['copies'] = Copy::query()->whereIn('id', $ids['copies'])->with('title')->get()
            ->mapWithKeys(fn (Copy $c) => [$c->id => "{$c->barcode} ({$c->title->title})"])->all();
        $this->loans = Loan::query()->whereIn('id', $ids['loans'])->with(['copy.title', 'member'])->get()
            ->mapWithKeys(fn (Loan $l) => [$l->id => [$l->copy->title->title, $l->member->name]])->all();
        $this->names['holds'] = Hold::query()->whereIn('id', $ids['holds'])->with(['title', 'member'])->get()
            ->mapWithKeys(fn (Hold $h) => [$h->id => "{$h->title->title} for {$h->member->name}"])->all();
        $this->names['fines'] = Fine::query()->whereIn('id', $ids['fines'])->with(['loan.copy.title', 'member'])->get()
            ->mapWithKeys(fn (Fine $f) => [$f->id => "{$f->member->name}, {$f->loan->copy->title->title}"])->all();
    }

    /** @return array<string, mixed> */
    public function present(AuditEvent $event): array
    {
        $details = $event->details;
        foreach (['member_id' => ['users', 'member'], 'copy_id' => ['copies', 'copy'], 'title_id' => ['titles', 'title']] as $key => [$type, $label]) {
            if (is_int($details[$key] ?? null) && isset($this->names[$type][$details[$key]])) {
                unset($details[$key]);
                $details[$label] = $this->names[$type][$event->details[$key]];
            }
        }
        unset($details['remember']);

        return [
            ...Present::audit($event),
            'details' => $details,
            'subject' => $this->subject($event),
        ];
    }

    private function subject(AuditEvent $event): ?string
    {
        if ($event->subject_id === null) {
            return null;
        }
        if ($event->subject_type !== 'loans') {
            return $this->names[$event->subject_type][$event->subject_id] ?? null;
        }
        if (! isset($this->loans[$event->subject_id])) {
            return null;
        }

        // A loan reads "Dune to Huda" when it is lent and "Dune from Huda"
        // when it comes back.
        [$book, $member] = $this->loans[$event->subject_id];

        return $book.($event->action === 'loan.returned' ? ' from ' : ' to ').$member;
    }
}
