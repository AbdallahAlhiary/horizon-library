<?php

namespace Database\Seeders;

use App\Domain\Accounts\AccountService;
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
            $this->at($today->subDays(60), fn () => $this->accountsAndCatalogue($password));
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

        $titleService = app(TitleService::class);
        $copies = app(CopyService::class);
        $barcode = 1;
        foreach ($this->catalogue() as $key => [$attributes, $authors, $subjects, $count, $location]) {
            $title = $titleService->create($this->desk, $attributes, $authors, $subjects);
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

    private function at(CarbonImmutable $moment, \Closure $work): void
    {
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
        ];
    }
}
