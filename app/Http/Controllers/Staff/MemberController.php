<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Accounts\AccountService;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Presenters\MemberRecord;
use App\Http\Presenters\Present;
use App\Models\AuditEvent;
use App\Models\Loan;
use App\Models\MemberType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class MemberController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'suspended'])],
        ]);
        $q = trim($filters['q'] ?? '');
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($q)).'%';

        $members = User::query()->where('role', Role::Member)->with('memberType')
            ->withCount(['loans as open_loans_count' => fn (Builder $l) => $l->whereNull('returned_at')])
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(email) like ?', [$like])->orWhere('card_number', 'like', $like)))
            ->when($filters['status'] ?? null, fn (Builder $b, $s) => $b->where('status', $s))
            ->orderBy('name')->paginate(25)->withQueryString()
            ->through(fn (User $u) => [...Present::memberSummary($u), 'open_loans' => $u->open_loans_count ?? 0]);

        return Inertia::render('members/index', [
            'members' => $members,
            'filters' => ['q' => $q, 'status' => $filters['status'] ?? null],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('members/create', [
            'memberTypes' => MemberType::query()->orderBy('name')->get(['id', 'name', 'loan_days', 'max_loans']),
            'suggestedCard' => $this->nextCardNumber(),
        ]);
    }

    public function store(Request $request, AccountService $accounts): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:254', Rule::unique('users', 'email')],
            'card_number' => ['required', 'regex:/^\d{8,16}$/', Rule::unique('users', 'card_number')],
            'member_type_id' => ['required', 'integer', Rule::exists('member_types', 'id')],
            'password' => ['required', 'string', Password::defaults()],
        ], [
            'card_number.regex' => 'A card number is 8 to 16 digits.',
            'card_number.unique' => 'Another member already has this card number.',
            'email.unique' => 'An account with this email already exists.',
        ]);

        $member = $accounts->registerMember($request->user(), $data['name'], $data['email'], $data['password'],
            $data['card_number'], MemberType::query()->findOrFail((int) $data['member_type_id']));

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$member->name} is registered with card {$member->card_number}."]);

        return to_route('members.show', $member);
    }

    public function show(Request $request, User $member, MemberRecord $records): Response
    {
        abort_unless($member->isMember(), 404);

        return Inertia::render('members/show', [
            'member' => [
                ...$records->build($member),
                'joined_at' => Present::time($member->created_at),
            ],
            'history' => Loan::query()->where('member_id', $member->id)->whereNotNull('returned_at')
                ->with(['copy.title.authors'])->latest('returned_at')->limit(15)->get()
                ->map(fn (Loan $l) => [
                    'id' => $l->id, 'title' => $l->copy->title->title, 'barcode' => $l->copy->barcode,
                    'loaned_at' => Present::time($l->loaned_at), 'returned_at' => Present::time($l->returned_at),
                ])->all(),
            'events' => AuditEvent::query()->where('subject_type', 'users')->where('subject_id', $member->id)
                ->with('actor')->latest('occurred_at')->limit(10)->get()
                ->map(fn (AuditEvent $e) => Present::audit($e))->all(),
        ]);
    }

    /** The next free card number after the highest one in use. */
    private function nextCardNumber(): string
    {
        $max = User::query()->whereNotNull('card_number')->whereRaw('length(card_number) = 10')->max('card_number');

        return $max ? str_pad((string) ((int) $max + 1), 10, '0', STR_PAD_LEFT) : '2026000001';
    }
}
