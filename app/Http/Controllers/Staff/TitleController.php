<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Catalogue\TitleService;
use App\Http\Controllers\Controller;
use App\Models\Subject;
use App\Models\Title;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TitleController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('titles/form', ['title' => null, 'subjects' => $this->subjects()]);
    }

    public function store(Request $request, TitleService $titles): RedirectResponse
    {
        [$attributes, $authors, $subjects] = $this->validated($request);
        $title = $titles->create($request->user(), $attributes, $authors, $subjects);

        Inertia::flash('toast', ['type' => 'success', 'message' => "\"{$title->title}\" is in the catalogue. Add its copies next."]);

        return to_route('catalogue.show', $title);
    }

    public function edit(Title $title): Response
    {
        $title->load(['authors', 'subjects']);

        return Inertia::render('titles/form', [
            'title' => [
                'id' => $title->id,
                ...$title->only(['isbn13', 'title', 'subtitle', 'edition', 'publisher', 'published_year', 'call_number', 'language', 'summary']),
                'authors' => $title->authors->pluck('name')->all(),
                'subjects' => $title->subjects->pluck('name')->all(),
            ],
            'subjects' => $this->subjects(),
        ]);
    }

    public function update(Request $request, Title $title, TitleService $titles): RedirectResponse
    {
        [$attributes, $authors, $subjects] = $this->validated($request, $title);
        $titles->update($request->user(), $title, $attributes, $authors, $subjects);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Changes to the record are saved.']);

        return to_route('catalogue.show', $title);
    }

    /** @return array{0: array<string, mixed>, 1: list<string>, 2: list<string>} */
    private function validated(Request $request, ?Title $title = null): array
    {
        $request->merge(['isbn13' => preg_replace('/[^0-9X]/i', '', (string) $request->input('isbn13')) ?: null]);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:300'],
            'subtitle' => ['nullable', 'string', 'max:300'],
            'isbn13' => ['nullable', 'digits:13', Rule::unique('titles', 'isbn13')->ignore($title?->id),
                fn ($attr, $value, $fail) => TitleService::validIsbn13((string) $value) || $fail('This ISBN-13 has a wrong check digit.')],
            'edition' => ['nullable', 'string', 'max:60'],
            'publisher' => ['nullable', 'string', 'max:200'],
            'published_year' => ['nullable', 'integer', 'between:1450,2100'],
            'call_number' => ['nullable', 'string', 'max:40'],
            'language' => ['required', 'string', 'regex:/^[a-z]{2}$/'],
            'summary' => ['nullable', 'string', 'max:4000'],
            'authors' => ['required', 'array', 'min:1', 'max:12'],
            'authors.*' => ['required', 'string', 'max:200', 'distinct'],
            'subjects' => ['nullable', 'array', 'max:12'],
            'subjects.*' => ['required', 'string', 'max:120', 'distinct'],
        ], [
            'isbn13.unique' => 'Another title already has this ISBN.',
            'isbn13.digits' => 'An ISBN-13 has 13 digits.',
            'authors.required' => 'Add at least one author.',
            'language.regex' => 'Use a two-letter language code such as en or ar.',
        ]);

        return [
            collect($data)->only(['isbn13', 'title', 'subtitle', 'edition', 'publisher', 'published_year', 'call_number', 'language', 'summary'])->all(),
            array_values(array_map('trim', $data['authors'])),
            array_values(array_map('trim', $data['subjects'] ?? [])),
        ];
    }

    /** @return list<string> */
    private function subjects(): array
    {
        return array_values(Subject::query()->orderBy('name')->get(['name'])->map(fn (Subject $s) => $s->name)->all());
    }
}
