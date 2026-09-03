<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ExhibitionStatus;
use App\Http\Controllers\Admin\Concerns\HasDataTable;
use App\Http\Requests\Admin\ExhibitionRequest;
use App\Models\Exhibition;
use App\Support\Admin\ExhibitionSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Exhibition CRUD.
 *
 * Deleting cascades to the submissions -- members' entries only mean anything
 * in the context of the exhibition they were made for, so orphaning them would
 * leave rows nothing can render. The confirmation on the listing says so.
 */
class ExhibitionController extends AdminController
{
    use HasDataTable;

    public function index(Request $request): View
    {
        $exhibitions = $this->paginateDataTable(
            Exhibition::query()->withCount([
                'submissions',
                'submissions as submitted_count' => fn ($query) => $query->submitted(),
            ]),
            searchable: ['title', 'theme'],
            sortable: ['title', 'submission_start_at', 'submission_end_at', 'status'],
            defaultSort: 'submission_start_at',
            defaultDirection: 'desc',
        );

        return view('admin::pages.exhibitions.index', ['exhibitions' => $exhibitions]);
    }

    public function create(): View
    {
        return view('admin::pages.exhibitions.create', $this->formData());
    }

    public function store(ExhibitionRequest $request): RedirectResponse
    {
        $exhibition = Exhibition::query()->create($request->safe()->except('cover'));

        $this->syncCover($request, $exhibition);

        return $this->redirectWithSuccess('admin.exhibitions.index', __('Exhibition created.'));
    }

    public function edit(Exhibition $exhibition): View
    {
        return view('admin::pages.exhibitions.edit', [
            'exhibition' => $exhibition,
        ] + $this->formData());
    }

    public function update(ExhibitionRequest $request, Exhibition $exhibition): RedirectResponse
    {
        $exhibition->update($request->safe()->except('cover'));

        $this->syncCover($request, $exhibition);

        return $this->redirectWithSuccess('admin.exhibitions.index', __('Exhibition updated.'));
    }

    public function destroy(Exhibition $exhibition): RedirectResponse
    {
        $exhibition->delete();

        return $this->redirectWithSuccess('admin.exhibitions.index', __('Exhibition deleted.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        return [
            'statusOptions' => ExhibitionStatus::options(),
            // Shown as the placeholder on the drafts field, so an admin can see
            // what "leave blank" will actually allow.
            'defaults' => ExhibitionSettings::defaults(),
        ];
    }

    private function syncCover(ExhibitionRequest $request, Exhibition $exhibition): void
    {
        if ($request->hasFile('cover')) {
            // singleFile() on the collection replaces the previous cover and
            // deletes it, so no explicit clear is needed.
            $exhibition->addMediaFromRequest('cover')->toMediaCollection(Exhibition::COVER_COLLECTION);
        }
    }
}
