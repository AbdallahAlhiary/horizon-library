<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Catalogue\CopyService;
use App\Enums\CopyStatus;
use App\Http\Controllers\Controller;
use App\Models\Copy;
use App\Models\Title;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CopyController extends Controller
{
    public function store(Request $request, Title $title, CopyService $copies): RedirectResponse
    {
        $request->merge(['barcode' => strtoupper(trim((string) $request->input('barcode')))]);
        $data = $request->validate([
            'barcode' => ['required', 'regex:/^[A-Z0-9-]{4,20}$/', Rule::unique('copies', 'barcode')],
            'location' => ['required', 'string', 'max:80'],
            'note' => ['nullable', 'string', 'max:300'],
        ], [
            'barcode.regex' => 'A barcode is 4 to 20 letters, digits or dashes.',
            'barcode.unique' => 'Another copy already has this barcode.',
        ]);

        $copy = $copies->add($request->user(), $title, $data['barcode'], $data['location'], $data['note'] ?? null)->refresh();

        Inertia::flash('toast', ['type' => 'success', 'message' => $copy->status === CopyStatus::OnHoldShelf
            ? "Copy {$copy->barcode} added. A member was waiting, so put it on the hold shelf."
            : "Copy {$copy->barcode} added. It is available to borrow."]);

        return back();
    }

    public function update(Request $request, Copy $copy, CopyService $copies): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_map(fn (CopyStatus $s) => $s->value, CopyStatus::manual()))],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $copy = $copies->setStatus($request->user(), $copy, CopyStatus::from($data['status']), $data['note'] ?? null)->refresh();

        Inertia::flash('toast', ['type' => 'success', 'message' => $copy->status === CopyStatus::OnHoldShelf
            ? "Copy {$copy->barcode} goes to the hold shelf: a member is waiting for it."
            : "Copy {$copy->barcode} is now marked {$copy->status->label()}."]);

        return back();
    }
}
