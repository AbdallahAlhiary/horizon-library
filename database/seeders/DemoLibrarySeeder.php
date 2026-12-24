<?php

namespace Database\Seeders;

use App\Domain\Accounts\AccountService;
use App\Domain\AuditLog;
use App\Domain\Catalogue\CopyService;
use App\Domain\Catalogue\TitleService;
use App\Domain\Circulation\CirculationService;
use App\Domain\Circulation\HoldService;
use App\Domain\Fines\FineService;
use App\Domain\Maintenance\MaintenanceRunner;
use App\Enums\AccountStatus;
use App\Enums\CopyStatus;
use App\Enums\Role;
use App\Models\MemberType;
use App\Models\Title;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * A small working library for the demo. People are fictional; books are
 * real titles with their published details. History is created through the
 * same services the app uses, at dates relative to today, so the demo always
 * has an overdue loan, an item due soon, a waiting queue and a hold ready
 * for pickup, whenever it is seeded.
 */
class DemoLibrarySeeder extends Seeder
{
    /** Row in maintenance_runs that marks a database built by this seeder (see demo:prepare). */
    public const MARKER = 'demo.seeded';

    /** One line on each book, written for this demo. */
    private const SUMMARIES = [
        'ddia' => 'How databases, queues and streams really behave when machines fail, and how to choose between them.',
        'clean-code' => 'Small functions, honest names and the habits that keep a codebase readable for the next person.',
        'pragmatic' => 'Short, practical lessons on building software that can change, from first sketch to release.',
        'sicp' => 'Computing taught from the ground up in Scheme: procedures, data, state and, finally, interpreters.',
        'clrs' => 'The standard reference for algorithms, with the proofs and the running times worked through.',
        'refactoring' => 'A catalogue of small, safe steps for improving the design of code that already works.',
        'code' => 'From torch signals and relays to a working computer, one idea at a time.',
        'dont-make-me-think' => 'Why good pages explain themselves, and how to test yours with three people and a morning.',
        'everyday-things' => 'Why doors, taps and stoves confuse us, and what designers owe the people who use them.',
        'database-concepts' => 'A full course in databases: the relational model, SQL, storage, transactions and distribution.',
        'head-first-patterns' => 'Object-oriented design patterns taught through pictures, puzzles and running examples.',
        'eloquent-js' => 'JavaScript from first principles, with projects that grow from a robot to a drawing program.',
        'thinking-fast' => 'Two ways of thinking, one quick and one careful, and the mistakes made when they trade places.',
        'sapiens' => 'How one kind of ape came to run the planet, told through stories, money and shared belief.',
        'nineteen-eighty-four' => 'Winston Smith rewrites yesterday\'s news for the Party, until he starts to keep a diary.',
        'mockingbird' => 'Scout Finch watches her father defend an innocent man in a town that has already decided.',
        'pride' => 'Elizabeth Bennet, Mr Darcy, and the slow work of admitting a first impression was wrong.',
        'left-hand' => 'An envoy alone on a frozen world whose people are neither men nor women.',
        'dune' => 'A desert planet, the one substance everyone needs, and a boy who may be what its people await.',
        'season-of-migration' => 'A man returns to his village on the Nile and finds a stranger with a London past.',
        'the-prophet' => 'Before his ship leaves, Almustafa speaks on love, work, children, joy and sorrow.',
        'hobbit' => 'Bilbo Baggins leaves a comfortable hole for thirteen dwarves, a mountain and a dragon.',
        'gatsby' => 'One summer of parties on Long Island, and the man who gives them for a light across the water.',
        'brave-new-world' => 'Everyone is content, by design. Then someone arrives who was not made that way.',
        'fahrenheit' => 'Guy Montag burns books for a living, and one night takes one home.',
        'solitude' => 'Seven generations of the Buendía family in Macondo, a town that rain and memory wear away.',
        'things-fall-apart' => 'Okonkwo has built his name in Umuofia. The missionaries are building something else.',
        'beloved' => 'Sethe escaped slavery eighteen years ago. The house at 124 has not let her forget it.',
        'neuromancer' => 'A burnt-out hacker, one last job, and an artificial mind with plans of its own.',
        'foundation' => 'A mathematician foresees the fall of an empire and hides the means to shorten the dark.',
        'kindred' => 'Dana is pulled from 1976 California to a Maryland plantation, again and again.',
        'frankenstein' => 'Victor Frankenstein makes a living being, then refuses to answer for it.',
        'palace-walk' => 'A Cairo family in the last years of the First World War, ruled by a father with two lives.',
        'cities-of-salt' => 'Oil is found under a desert oasis, and a whole way of life is moved out of its path.',
        'meditations' => 'Private notes a Roman emperor wrote to himself on duty, temper and time.',
        'guns-germs' => 'Why history unfolded so differently on different continents, argued from geography.',
        'brief-history' => 'Black holes, the big bang and the direction of time, with exactly one equation.',
        'cosmos' => 'Fifteen billion years of the universe, and the people who worked out how to read it.',
        'selfish-gene' => 'Evolution seen from the gene\'s side, where even kindness needs explaining.',
        'silent-spring' => 'The book that asked where the birds had gone, and changed how pesticides are used.',
        'orientalism' => 'How the West described the East, and what those descriptions were for.',
        'great-cities' => 'What makes a street safe and lively, learned by watching one instead of planning it.',
        'ways-of-seeing' => 'Seven essays, some without words, on what we are really looking at when we look at art.',
        'mythical-man-month' => 'Why adding people to a late project makes it later, and other things that are still true.',
        'design-patterns' => 'The original catalogue of twenty-three solutions to problems that keep coming back.',
        'c-language' => 'The language described by its makers, in under three hundred pages.',
        'ai-modern-approach' => 'Search, logic, learning and language in one volume: the field\'s standard textbook.',
        'grokking' => 'Binary search to dynamic programming, drawn by hand and explained in plain words.',
    ];

    /** The demo library's first day, counted back from today. */
    private const OPENED_DAYS_AGO = 100;

    private User $admin;

    private User $desk;

    /** @var array<string, User> */
    private array $members = [];

    /** @var array<string, Title> */
    private array $titles = [];

    public function run(): void
    {
        if (User::query()->exists()) {
            throw new RuntimeException('The database already has accounts. Seed only an empty database (migrate:fresh --seed).');
        }

        $password = (string) config('library.demo_password');
        if ($password === '') {
            if (app()->isProduction()) {
                throw new RuntimeException('Set DEMO_PASSWORD before seeding a production database.');
            }
            $password = 'password';
        }

        $today = CarbonImmutable::now();
        try {
            $this->at($today->subDays(self::OPENED_DAYS_AGO), fn () => $this->accountsAndCatalogue($password));
            $this->history($today);
        } finally {
            Carbon::setTestNow();
        }

        app(MaintenanceRunner::class)->run();

        DB::table('maintenance_runs')->upsert(
            ['task' => self::MARKER, 'last_run_at' => now()],
            ['task'],
            ['last_run_at'],
        );
    }

    private function accountsAndCatalogue(string $password): void
    {
        $adult = MemberType::query()->create([
            'code' => 'adult', 'name' => 'Adult', 'loan_days' => 21, 'max_loans' => 6, 'max_renewals' => 2,
            'max_holds' => 5, 'hold_pickup_days' => 3, 'fine_per_day_minor' => 250, 'fine_cap_minor' => 5000,
            'block_threshold_minor' => 3000,
        ]);
        $student = MemberType::query()->create([
            'code' => 'student', 'name' => 'Student', 'loan_days' => 14, 'max_loans' => 8, 'max_renewals' => 3,
            'max_holds' => 5, 'hold_pickup_days' => 3, 'fine_per_day_minor' => 100, 'fine_cap_minor' => 2000,
            'block_threshold_minor' => 2000,
        ]);

        // The first administrator has nobody to create them, so they are written directly.
        $this->admin = (new User)->forceFill([
            'name' => 'Rana Haddad', 'email' => 'admin@horizon.test', 'password' => $password,
            'role' => Role::Admin, 'status' => AccountStatus::Active, 'email_verified_at' => now(),
        ]);
        $this->admin->save();

        $accounts = app(AccountService::class);
        $this->desk = $accounts->createStaff($this->admin, 'Omar Khalil', 'librarian@horizon.test', $password, Role::Librarian);
        $accounts->createStaff($this->admin, 'Dana Saleh', 'dana.saleh@horizon.test', $password, Role::Librarian);

        $people = [
            'layla' => ['Layla Nasser', 'member@horizon.test', $adult],
            'karim' => ['Karim Mansour', 'karim.mansour@horizon.test', $student],
            'huda' => ['Huda Azar', 'huda.azar@horizon.test', $adult],
            'sami' => ['Sami Odeh', 'sami.odeh@horizon.test', $student],
            'noor' => ['Noor Hamdan', 'noor.hamdan@horizon.test', $adult],
            'yousef' => ['Yousef Barakat', 'yousef.barakat@horizon.test', $adult],
            'maha' => ['Maha Qasem', 'maha.qasem@horizon.test', $student],
            'tariq' => ['Tariq Shami', 'tariq.shami@horizon.test', $adult],
            'salma' => ['Salma Jaber', 'salma.jaber@horizon.test', $student],
            'faris' => ['Faris Daoud', 'faris.daoud@horizon.test', $adult],
        ];
        $card = 20260001;
        foreach ($people as $key => [$name, $email, $type]) {
            $this->members[$key] = $accounts->registerMember($this->desk, $name, $email, $password, (string) $card++, $type);
        }

        // Later joiners share the hash made above: hashing is slow on purpose, and a
        // reset should not keep a visitor waiting.
        $more = [
            'nadia' => ['Nadia Khoury', $adult], 'zaid' => ['Zaid Rimawi', $student],
            'lina' => ['Lina Fakhoury', $student], 'rami' => ['Rami Tahan', $student],
            'hala' => ['Hala Zaidan', $adult], 'issa' => ['Issa Haddadin', $adult],
            'ruba' => ['Ruba Masri', $student], 'bilal' => ['Bilal Nimer', $adult],
        ];
        foreach ($more as $key => [$name, $type]) {
            $member = (new User)->forceFill([
                'name' => $name, 'email' => Str::of($name)->lower()->replace(' ', '.').'@horizon.test',
                'role' => Role::Member, 'status' => AccountStatus::Active,
                'card_number' => (string) $card++, 'member_type_id' => $type->id,
            ]);
            $member->setRawAttributes([...$member->getAttributes(), 'password' => $this->members['layla']->password]);
            $member->save();
            app(AuditLog::class)->record($this->desk, 'account.member_registered', $member, ['member_type' => $type->code]);
            $this->members[$key] = $member;
        }

        $titleService = app(TitleService::class);
        $copies = app(CopyService::class);
        $barcode = 1;
        foreach ($this->catalogue() as $key => [$attributes, $authors, $subjects, $count, $location]) {
            $title = $titleService->create($this->desk, [...$attributes, 'summary' => self::SUMMARIES[$key]], $authors, $subjects);
            for ($i = 0; $i < $count; $i++) {
                $copies->add($this->desk, $title, sprintf('HL-%05d', $barcode++), $location);
            }
            $this->titles[$key] = $title;
        }
    }

    private function history(CarbonImmutable $today): void
    {
        $circ = app(CirculationService::class);
        $holds = app(HoldService::class);
        $copies = app(CopyService::class);

        // Karim: a student loan returned 16 days late, partly paid.
        $this->at($today->subDays(35), fn () => $this->lend('karim', 'clean-code'));
        $this->at($today->subDays(5)->setTime(11, 0), function () use ($circ) {
            $fine = $circ->checkin($this->desk, $this->barcode('clean-code'))->fine;
            app(FineService::class)->recordPayment($this->desk, $fine, 600);
        });

        // Layla: an adult loan that is now overdue.
        $this->at($today->subDays(30), fn () => $this->lend('layla', 'ddia'));
        $this->at($today->subDays(20), fn () => $this->lend('layla', 'brave-new-world'));
        $this->at($today->subDays(12), fn () => $this->lend('layla', 'cities-of-salt'));

        // Huda: due in two days. Sami and Noor are queued behind her.
        $this->at($today->subDays(19), fn () => $this->lend('huda', 'dune'));
        $this->at($today->subDays(10), fn () => $holds->place($this->members['sami'], $this->members['sami'], $this->titles['dune']));
        $this->at($today->subDays(8), fn () => $holds->place($this->members['noor'], $this->members['noor'], $this->titles['dune']));

        // Yousef returns Sapiens yesterday; it goes to Maha, who has been waiting.
        $this->at($today->subDays(15), fn () => $this->lend('yousef', 'sapiens'));
        $this->at($today->subDays(12), fn () => $holds->place($this->members['maha'], $this->members['maha'], $this->titles['sapiens']));
        $this->at($today->subDays(1)->setTime(16, 30), fn () => $circ->checkin($this->desk, $this->barcode('sapiens')));

        // Ordinary traffic: loans returned on time, and a few still out.
        $this->at($today->subDays(40), fn () => $this->lend('tariq', 'pragmatic'));
        $this->at($today->subDays(26), fn () => $circ->checkin($this->desk, $this->barcode('pragmatic')));
        $this->at($today->subDays(9), function () {
            $this->lend('salma', 'eloquent-js');
            $this->lend('salma', 'clrs');
            $this->lend('faris', 'season-of-migration');
        });
        $this->at($today->subDays(3), fn () => $this->lend('noor', 'everyday-things'));

        // Copies out of service.
        $this->at($today->subDays(6), function () use ($copies) {
            $copies->setStatus($this->desk, $this->titles['sicp']->copies()->orderBy('barcode')->first(), CopyStatus::InRepair, 'Spine coming loose');
            $copies->setStatus($this->desk, $this->titles['nineteen-eighty-four']->copies()->orderBy('barcode')->first(), CopyStatus::Lost, 'Not returned after stock check');
        });

        // One suspended account.
        $this->at($today->subDays(2), fn () => app(AccountService::class)
            ->setStatus($this->desk, $this->members['faris'], AccountStatus::Suspended, 'Card reported lost by the member'));

        // More items out, due on different days, so the overview has a real week ahead of it.
        foreach ([
            [25, 'ruba', 'hobbit'], [17, 'zaid', 'ai-modern-approach'], [20, 'ruba', 'palace-walk'],
            [13, 'zaid', 'c-language'], [19, 'nadia', 'solitude'], [17, 'bilal', 'cosmos'],
            [10, 'rami', 'grokking'], [16, 'nadia', 'orientalism'], [15, 'bilal', 'fahrenheit'],
            [8, 'rami', 'selfish-gene'], [6, 'hala', 'mythical-man-month'], [12, 'issa', 'things-fall-apart'],
            [5, 'hala', 'kindred'], [9, 'issa', 'guns-germs'], [2, 'lina', 'neuromancer'],
            [4, 'lina', 'ways-of-seeing'], [1, 'maha', 'design-patterns'], [1, 'tariq', 'great-cities'],
        ] as $i => [$ago, $member, $title]) {
            $this->at($today->subDays($ago)->setTime(8 + $i % 7, ($i * 13) % 60), fn () => $this->lend($member, $title));
        }
        $this->pastLoans($today);
    }

    /**
     * Three months of ordinary, finished loans, so the charts have something
     * true to count. They never touch the story above: each copy's past ends
     * before its first loan there, and late ones are fined by the same rule
     * and paid in full. Written in bulk because a demo reset runs while a
     * visitor may be waiting for the service to start.
     */
    private function pastLoans(CarbonImmutable $today): void
    {
        $random = new Randomizer(new Mt19937(20260001));
        $zone = (string) config('library.timezone');
        // Karim's record stays exactly as the story tells it.
        $people = array_values(array_diff_key($this->members, ['karim' => true]));
        $firstLoan = DB::table('loans')->selectRaw('copy_id, min(loaned_at) as at')->groupBy('copy_id')->pluck('at', 'copy_id');
        $favourites = ['ddia', 'clean-code', 'dune', 'sapiens', 'pragmatic', 'hobbit', 'solitude', 'mockingbird', 'neuromancer', 'cosmos'];
        $loans = [];

        foreach ($this->titles as $key => $title) {
            $favourite = in_array($key, $favourites, true);
            // Nobody borrows the same title twice, so no history contradicts itself.
            $readers = array_flip(DB::table('loans')->join('copies', 'copies.id', '=', 'loans.copy_id')->where('title_id', $title->id)->pluck('member_id')->all());
            foreach ($title->copies()->orderBy('barcode')->get() as $copy) {
                $end = isset($firstLoan[$copy->id]) ? CarbonImmutable::parse($firstLoan[$copy->id])->subDay() : $today->subDay();
                if ($copy->status === CopyStatus::InRepair || $copy->status === CopyStatus::Lost) {
                    $end = $today->subDays(7);
                }
                $day = $today->subDays(self::OPENED_DAYS_AGO - 2)->addDays($random->getInt(0, 12));
                while (true) {
                    $fresh = array_values(array_filter($people, fn (User $p) => ! isset($readers[$p->id])));
                    if ($fresh === []) {
                        break;
                    }
                    $member = $fresh[$random->getInt(0, count($fresh) - 1)];
                    $type = $member->memberType;
                    $out = $this->deskMoment($day, $random, $zone);
                    // Layla is the member most visitors sign in as: she is never late here.
                    $late = $member->id !== $this->members['layla']->id && $random->getInt(1, 100) <= 13;
                    $kept = $late ? $type->loan_days + $random->getInt(1, 6) : $random->getInt(4, $type->loan_days - 1);
                    $back = $this->deskMoment($day->addDays($kept), $random, $zone);
                    if ($back->gte($end)) {
                        break;
                    }
                    $readers[$member->id] = true;
                    $due = $out->setTimezone($zone)->startOfDay()->addDays($type->loan_days);
                    $daysLate = max(0, (int) $due->diffInDays($back->setTimezone($zone)->startOfDay(), false));
                    $loans[] = [
                        'copy_id' => $copy->id, 'member_id' => $member->id, 'issued_by' => $this->desk->id,
                        'loaned_at' => $out->utc(), 'due_on' => $due->toDateString(), 'returned_at' => $back->utc(), 'returned_by' => $this->desk->id,
                        'fine_per_day_minor' => $type->fine_per_day_minor, 'fine_cap_minor' => $type->fine_cap_minor,
                        'created_at' => $out->utc(), 'updated_at' => $back->utc(),
                        'days_late' => $daysLate,
                    ];
                    $day = $back->setTimezone($zone)->startOfDay()->addDays(($favourite ? $random->getInt(1, 4) : $random->getInt(4, 22)));
                }
            }
        }

        usort($loans, fn (array $a, array $b) => $a['loaned_at'] <=> $b['loaned_at']);
        DB::transaction(function () use ($loans) {
            $events = [];
            foreach (array_chunk($loans, 200) as $chunk) {
                DB::table('loans')->insert(array_map(fn (array $l) => array_diff_key($l, ['days_late' => true]), $chunk));
            }
            $ids = DB::table('loans')->whereNotNull('returned_at')->get(['id', 'copy_id', 'loaned_at'])
                ->mapWithKeys(fn (object $l) => [$l->copy_id.'@'.CarbonImmutable::parse($l->loaned_at)->getTimestamp() => $l->id]);
            $fines = [];
            foreach ($loans as $loan) {
                $id = $ids[$loan['copy_id'].'@'.$loan['loaned_at']->getTimestamp()];
                $amount = min($loan['days_late'] * $loan['fine_per_day_minor'], $loan['fine_cap_minor']);
                if ($amount > 0) {
                    $fines[] = ['loan_id' => $id, 'member_id' => $loan['member_id'], 'amount_minor' => $amount, 'days_overdue' => $loan['days_late'], 'assessed_at' => $loan['returned_at']];
                }
                $shared = ['actor_id' => $this->desk->id, 'subject_type' => 'loans', 'subject_id' => $id];
                $events[] = [...$shared, 'action' => 'loan.issued', 'occurred_at' => $loan['loaned_at'],
                    'details' => json_encode(['copy_id' => $loan['copy_id'], 'member_id' => $loan['member_id']])];
                $events[] = [...$shared, 'action' => 'loan.returned', 'occurred_at' => $loan['returned_at'],
                    'details' => json_encode(array_filter(['copy_id' => $loan['copy_id'], 'days_overdue' => $loan['days_late'] ?: null, 'fine_minor' => $amount ?: null]))];
            }
            DB::table('fines')->insert($fines);
            $charged = DB::table('fines')->whereIn('loan_id', array_column($fines, 'loan_id'))->get();
            DB::table('fine_settlements')->insert($charged->map(fn (object $f) => [
                'fine_id' => $f->id, 'kind' => 'payment', 'amount_minor' => $f->amount_minor,
                'recorded_by' => $this->desk->id, 'recorded_at' => $f->assessed_at,
            ])->all());
            foreach ($charged as $fine) {
                $events[] = ['actor_id' => $this->desk->id, 'subject_type' => 'fines', 'subject_id' => $fine->id, 'action' => 'fine.payment',
                    'occurred_at' => $fine->assessed_at, 'details' => json_encode(['amount_minor' => $fine->amount_minor, 'note' => null])];
            }
            foreach (array_chunk($events, 200) as $chunk) {
                DB::table('audit_events')->insert($chunk);
            }
        });
    }

    /** A plausible time at the desk: closed on Fridays, busiest late in the afternoon. */
    private function deskMoment(CarbonImmutable $day, Randomizer $random, string $zone): CarbonImmutable
    {
        $day = $day->setTimezone($zone);
        if ($day->isFriday()) {
            $day = $day->addDay();
        }
        $hours = $day->isSaturday() ? [10, 11, 11, 12, 12, 13, 13, 14] : [9, 10, 11, 11, 12, 13, 14, 15, 15, 16, 16, 16, 17, 17, 17, 18];

        return $day->setTime($hours[$random->getInt(0, count($hours) - 1)], $random->getInt(0, 59), $random->getInt(0, 59));
    }

    private function lend(string $member, string $title): void
    {
        app(CirculationService::class)->checkout($this->desk, $this->members[$member], $this->barcode($title));
    }

    /** First copy of the title that is free to lend, or the one on loan when checking in. */
    private function barcode(string $title): string
    {
        $copies = $this->titles[$title]->copies()->orderBy('barcode')->get();

        return ($copies->firstWhere('status', CopyStatus::OnLoan) ?? $copies->firstWhere('status', CopyStatus::Available))->barcode;
    }

    /** Act at a moment in the past, moved into opening hours when the demo is rebuilt at night. */
    private function at(CarbonImmutable $moment, \Closure $work): void
    {
        $local = $moment->setTimezone((string) config('library.timezone'));
        if ($local->hour < 9 || $local->hour > 18) {
            $moment = $local->setTime(14, $local->minute)->setTimezone($moment->getTimezone());
        }
        Carbon::setTestNow($moment);
        $work();
    }

    /** @return array<string, array{0: array<string, mixed>, 1: list<string>, 2: list<string>, 3: int, 4: string}> */
    private function catalogue(): array
    {
        $stacks = 'Main stacks';
        $cs = 'Computing, floor 2';
        $fiction = 'Fiction';

        return [
            'ddia' => [['isbn13' => '9781449373320', 'title' => 'Designing Data-Intensive Applications', 'subtitle' => 'The Big Ideas Behind Reliable, Scalable, and Maintainable Systems', 'publisher' => "O'Reilly Media", 'published_year' => 2017, 'call_number' => '005.74 KLE'], ['Martin Kleppmann'], ['Databases', 'Distributed systems'], 2, $cs],
            'clean-code' => [['isbn13' => '9780132350884', 'title' => 'Clean Code', 'subtitle' => 'A Handbook of Agile Software Craftsmanship', 'publisher' => 'Prentice Hall', 'published_year' => 2008, 'call_number' => '005.1 MAR'], ['Robert C. Martin'], ['Software engineering'], 2, $cs],
            'pragmatic' => [['isbn13' => '9780135957059', 'title' => 'The Pragmatic Programmer', 'subtitle' => 'Your Journey to Mastery', 'edition' => '20th anniversary edition', 'publisher' => 'Addison-Wesley', 'published_year' => 2019, 'call_number' => '005.1 THO'], ['David Thomas', 'Andrew Hunt'], ['Software engineering'], 1, $cs],
            'sicp' => [['isbn13' => '9780262510875', 'title' => 'Structure and Interpretation of Computer Programs', 'edition' => '2nd edition', 'publisher' => 'MIT Press', 'published_year' => 1996, 'call_number' => '005.13 ABE'], ['Harold Abelson', 'Gerald Jay Sussman'], ['Programming languages'], 2, $cs],
            'clrs' => [['isbn13' => '9780262033848', 'title' => 'Introduction to Algorithms', 'edition' => '3rd edition', 'publisher' => 'MIT Press', 'published_year' => 2009, 'call_number' => '005.1 COR'], ['Thomas H. Cormen', 'Charles E. Leiserson', 'Ronald L. Rivest', 'Clifford Stein'], ['Algorithms'], 3, $cs],
            'refactoring' => [['isbn13' => '9780134757599', 'title' => 'Refactoring', 'subtitle' => 'Improving the Design of Existing Code', 'edition' => '2nd edition', 'publisher' => 'Addison-Wesley', 'published_year' => 2018, 'call_number' => '005.16 FOW'], ['Martin Fowler'], ['Software engineering'], 1, $cs],
            'code' => [['isbn13' => '9780735611313', 'title' => 'Code', 'subtitle' => 'The Hidden Language of Computer Hardware and Software', 'publisher' => 'Microsoft Press', 'published_year' => 2000, 'call_number' => '004 PET'], ['Charles Petzold'], ['Computer architecture'], 1, $cs],
            'dont-make-me-think' => [['isbn13' => '9780321965516', 'title' => "Don't Make Me Think, Revisited", 'subtitle' => 'A Common Sense Approach to Web Usability', 'publisher' => 'New Riders', 'published_year' => 2014, 'call_number' => '006.7 KRU'], ['Steve Krug'], ['User experience'], 1, $cs],
            'everyday-things' => [['isbn13' => '9780465050659', 'title' => 'The Design of Everyday Things', 'edition' => 'Revised and expanded edition', 'publisher' => 'Basic Books', 'published_year' => 2013, 'call_number' => '620.82 NOR'], ['Don Norman'], ['Design', 'User experience'], 1, $stacks],
            'database-concepts' => [['isbn13' => '9780078022159', 'title' => 'Database System Concepts', 'edition' => '7th edition', 'publisher' => 'McGraw-Hill', 'published_year' => 2019, 'call_number' => '005.74 SIL'], ['Abraham Silberschatz', 'Henry F. Korth', 'S. Sudarshan'], ['Databases'], 2, $cs],
            'head-first-patterns' => [['isbn13' => '9781492078005', 'title' => 'Head First Design Patterns', 'edition' => '2nd edition', 'publisher' => "O'Reilly Media", 'published_year' => 2020, 'call_number' => '005.12 FRE'], ['Eric Freeman', 'Elisabeth Robson'], ['Software engineering'], 1, $cs],
            'eloquent-js' => [['isbn13' => '9781593279509', 'title' => 'Eloquent JavaScript', 'subtitle' => 'A Modern Introduction to Programming', 'edition' => '3rd edition', 'publisher' => 'No Starch Press', 'published_year' => 2018, 'call_number' => '005.133 HAV'], ['Marijn Haverbeke'], ['Programming languages', 'Web development'], 2, $cs],
            'thinking-fast' => [['isbn13' => '9780374275631', 'title' => 'Thinking, Fast and Slow', 'publisher' => 'Farrar, Straus and Giroux', 'published_year' => 2011, 'call_number' => '153.42 KAH'], ['Daniel Kahneman'], ['Psychology'], 1, $stacks],
            'sapiens' => [['isbn13' => '9780062316097', 'title' => 'Sapiens', 'subtitle' => 'A Brief History of Humankind', 'publisher' => 'Harper', 'published_year' => 2015, 'call_number' => '909 HAR'], ['Yuval Noah Harari'], ['History'], 1, $stacks],
            'nineteen-eighty-four' => [['isbn13' => '9780451524935', 'title' => 'Nineteen Eighty-Four', 'publisher' => 'Signet Classics', 'published_year' => 1961, 'call_number' => 'F ORW'], ['George Orwell'], ['Fiction', 'Dystopian fiction'], 2, $fiction],
            'mockingbird' => [['isbn13' => '9780061120084', 'title' => 'To Kill a Mockingbird', 'publisher' => 'Harper Perennial Modern Classics', 'published_year' => 2006, 'call_number' => 'F LEE'], ['Harper Lee'], ['Fiction'], 2, $fiction],
            'pride' => [['isbn13' => '9780141439518', 'title' => 'Pride and Prejudice', 'publisher' => 'Penguin Classics', 'published_year' => 2003, 'call_number' => 'F AUS'], ['Jane Austen'], ['Fiction', 'Classics'], 2, $fiction],
            'left-hand' => [['isbn13' => '9780441478125', 'title' => 'The Left Hand of Darkness', 'publisher' => 'Ace Books', 'published_year' => 1987, 'call_number' => 'F LEG'], ['Ursula K. Le Guin'], ['Science fiction'], 1, $fiction],
            'dune' => [['isbn13' => '9780441172719', 'title' => 'Dune', 'publisher' => 'Ace Books', 'published_year' => 1990, 'call_number' => 'F HER'], ['Frank Herbert'], ['Science fiction'], 1, $fiction],
            'season-of-migration' => [['isbn13' => '9781590173022', 'title' => 'Season of Migration to the North', 'publisher' => 'New York Review Books', 'published_year' => 2009, 'call_number' => 'F SAL'], ['Tayeb Salih'], ['Fiction', 'Arabic literature in translation'], 1, $fiction],
            'the-prophet' => [['isbn13' => '9780394404288', 'title' => 'The Prophet', 'publisher' => 'Alfred A. Knopf', 'published_year' => 1923, 'call_number' => '811 GIB'], ['Kahlil Gibran'], ['Poetry'], 1, $stacks],
            'hobbit' => [['isbn13' => '9780547928227', 'title' => 'The Hobbit', 'publisher' => 'Mariner Books', 'published_year' => 2012, 'call_number' => 'F TOL'], ['J. R. R. Tolkien'], ['Fantasy'], 1, $fiction],
            'gatsby' => [['isbn13' => '9780743273565', 'title' => 'The Great Gatsby', 'publisher' => 'Scribner', 'published_year' => 2004, 'call_number' => 'F FIT'], ['F. Scott Fitzgerald'], ['Fiction', 'Classics'], 1, $fiction],
            'brave-new-world' => [['isbn13' => '9780060850524', 'title' => 'Brave New World', 'publisher' => 'Harper Perennial Modern Classics', 'published_year' => 2006, 'call_number' => 'F HUX'], ['Aldous Huxley'], ['Science fiction', 'Dystopian fiction'], 1, $fiction],
            'fahrenheit' => [['isbn13' => '9781451673319', 'title' => 'Fahrenheit 451', 'publisher' => 'Simon & Schuster', 'published_year' => 2012, 'call_number' => 'F BRA'], ['Ray Bradbury'], ['Science fiction', 'Dystopian fiction'], 1, $fiction],
            'solitude' => [['isbn13' => '9780060883287', 'title' => 'One Hundred Years of Solitude', 'publisher' => 'Harper Perennial Modern Classics', 'published_year' => 2006, 'call_number' => 'F GAR'], ['Gabriel García Márquez'], ['Fiction'], 2, $fiction],
            'things-fall-apart' => [['isbn13' => '9780385474542', 'title' => 'Things Fall Apart', 'publisher' => 'Anchor Books', 'published_year' => 1994, 'call_number' => 'F ACH'], ['Chinua Achebe'], ['Fiction'], 1, $fiction],
            'beloved' => [['isbn13' => '9781400033416', 'title' => 'Beloved', 'publisher' => 'Vintage International', 'published_year' => 2004, 'call_number' => 'F MOR'], ['Toni Morrison'], ['Fiction'], 1, $fiction],
            'neuromancer' => [['isbn13' => '9780441569595', 'title' => 'Neuromancer', 'publisher' => 'Ace Books', 'published_year' => 1984, 'call_number' => 'F GIB'], ['William Gibson'], ['Science fiction'], 1, $fiction],
            'foundation' => [['isbn13' => '9780553293357', 'title' => 'Foundation', 'publisher' => 'Bantam Spectra', 'published_year' => 1991, 'call_number' => 'F ASI'], ['Isaac Asimov'], ['Science fiction'], 1, $fiction],
            'kindred' => [['isbn13' => '9780807083697', 'title' => 'Kindred', 'publisher' => 'Beacon Press', 'published_year' => 2004, 'call_number' => 'F BUT'], ['Octavia E. Butler'], ['Science fiction'], 1, $fiction],
            'frankenstein' => [['isbn13' => '9780486282114', 'title' => 'Frankenstein', 'publisher' => 'Dover Publications', 'published_year' => 1994, 'call_number' => 'F SHE'], ['Mary Shelley'], ['Classics', 'Science fiction'], 1, $fiction],
            'palace-walk' => [['isbn13' => '9780307947109', 'title' => 'Palace Walk', 'subtitle' => 'The Cairo Trilogy, Volume 1', 'publisher' => 'Anchor Books', 'published_year' => 2011, 'call_number' => 'F MAH'], ['Naguib Mahfouz'], ['Fiction', 'Arabic literature in translation'], 1, $fiction],
            'cities-of-salt' => [['isbn13' => '9780394755267', 'title' => 'Cities of Salt', 'publisher' => 'Vintage International', 'published_year' => 1989, 'call_number' => 'F MUN'], ['Abdelrahman Munif'], ['Fiction', 'Arabic literature in translation'], 1, $fiction],
            'meditations' => [['isbn13' => '9780812968255', 'title' => 'Meditations', 'publisher' => 'Modern Library', 'published_year' => 2003, 'call_number' => '188 AUR'], ['Marcus Aurelius'], ['Philosophy'], 1, $stacks],
            'guns-germs' => [['isbn13' => '9780393317558', 'title' => 'Guns, Germs, and Steel', 'subtitle' => 'The Fates of Human Societies', 'publisher' => 'W. W. Norton', 'published_year' => 1999, 'call_number' => '303.4 DIA'], ['Jared Diamond'], ['History'], 1, $stacks],
            'brief-history' => [['isbn13' => '9780553380163', 'title' => 'A Brief History of Time', 'publisher' => 'Bantam Books', 'published_year' => 1998, 'call_number' => '523.1 HAW'], ['Stephen Hawking'], ['Science'], 2, $stacks],
            'cosmos' => [['isbn13' => '9780345539434', 'title' => 'Cosmos', 'publisher' => 'Ballantine Books', 'published_year' => 2013, 'call_number' => '520 SAG'], ['Carl Sagan'], ['Science'], 1, $stacks],
            'selfish-gene' => [['isbn13' => '9780198788607', 'title' => 'The Selfish Gene', 'edition' => '40th anniversary edition', 'publisher' => 'Oxford University Press', 'published_year' => 2016, 'call_number' => '576.8 DAW'], ['Richard Dawkins'], ['Science'], 1, $stacks],
            'silent-spring' => [['isbn13' => '9780618249060', 'title' => 'Silent Spring', 'publisher' => 'Houghton Mifflin', 'published_year' => 2002, 'call_number' => '363.7 CAR'], ['Rachel Carson'], ['Science'], 1, $stacks],
            'orientalism' => [['isbn13' => '9780394740676', 'title' => 'Orientalism', 'publisher' => 'Vintage Books', 'published_year' => 1979, 'call_number' => '950 SAI'], ['Edward W. Said'], ['History'], 1, $stacks],
            'great-cities' => [['isbn13' => '9780679741954', 'title' => 'The Death and Life of Great American Cities', 'publisher' => 'Vintage Books', 'published_year' => 1992, 'call_number' => '307.7 JAC'], ['Jane Jacobs'], ['Design'], 1, $stacks],
            'ways-of-seeing' => [['isbn13' => '9780140135152', 'title' => 'Ways of Seeing', 'publisher' => 'Penguin Books', 'published_year' => 1990, 'call_number' => '701 BER'], ['John Berger'], ['Design'], 1, $stacks],
            'mythical-man-month' => [['isbn13' => '9780201835953', 'title' => 'The Mythical Man-Month', 'subtitle' => 'Essays on Software Engineering', 'edition' => 'Anniversary edition', 'publisher' => 'Addison-Wesley', 'published_year' => 1995, 'call_number' => '005.1 BRO'], ['Frederick P. Brooks Jr.'], ['Software engineering'], 1, $cs],
            'design-patterns' => [['isbn13' => '9780201633610', 'title' => 'Design Patterns', 'subtitle' => 'Elements of Reusable Object-Oriented Software', 'publisher' => 'Addison-Wesley', 'published_year' => 1994, 'call_number' => '005.12 GAM'], ['Erich Gamma', 'Richard Helm', 'Ralph Johnson', 'John Vlissides'], ['Software engineering'], 1, $cs],
            'c-language' => [['isbn13' => '9780131103627', 'title' => 'The C Programming Language', 'edition' => '2nd edition', 'publisher' => 'Prentice Hall', 'published_year' => 1988, 'call_number' => '005.133 KER'], ['Brian W. Kernighan', 'Dennis M. Ritchie'], ['Programming languages'], 1, $cs],
            'ai-modern-approach' => [['isbn13' => '9780134610993', 'title' => 'Artificial Intelligence: A Modern Approach', 'edition' => '4th edition', 'publisher' => 'Pearson', 'published_year' => 2020, 'call_number' => '006.3 RUS'], ['Stuart Russell', 'Peter Norvig'], ['Algorithms'], 2, $cs],
            'grokking' => [['isbn13' => '9781617292231', 'title' => 'Grokking Algorithms', 'publisher' => 'Manning', 'published_year' => 2016, 'call_number' => '005.1 BHA'], ['Aditya Bhargava'], ['Algorithms'], 1, $cs],
        ];
    }
}
