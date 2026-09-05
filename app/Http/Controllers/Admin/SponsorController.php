<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HasDataTable;
use App\Http\Requests\Admin\SponsorRequest;
use App\Models\Exhibition;
use App\Models\Sponsor;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Sponsors: who is backing the platform, and until when.
 */
class SponsorController extends AdminController
{
    use HasDataTable;

    public function index(): View
    {
        return view('admin::pages.sponsors.index', [
            'sponsors' => $this->paginateDataTable(
                Sponsor::query()->withCount('adSlots'),
                searchable: ['name', 'website'],
                sortable: ['name', 'contract_ends_on', 'created_at'],
                defaultSort: 'created_at',
                defaultDirection: 'desc',
            ),
        ]);
    }

    public function create(): View
    {
        return view('admin::pages.sponsors.create', [
            'sponsor' => null,
            'exhibitions' => $this->exhibitionOptions(),
            'selected' => [],
        ]);
    }

    public function store(SponsorRequest $request): RedirectResponse
    {
        $sponsor = Sponsor::query()->create($request->safe()->except(['logo', 'exhibitions']));

        $this->syncLogo($request, $sponsor);
        $sponsor->exhibitions()->sync($request->input('exhibitions', []));

        return $this->redirectWithSuccess('admin.sponsors.index', __('Sponsor added.'));
    }

    public function edit(Sponsor $sponsor): View
    {
        return view('admin::pages.sponsors.edit', [
            'sponsor' => $sponsor,
            'exhibitions' => $this->exhibitionOptions(),
            'selected' => $sponsor->exhibitions()->pluck('exhibitions.id')->all(),
        ]);
    }

    public function update(SponsorRequest $request, Sponsor $sponsor): RedirectResponse
    {
        $sponsor->update($request->safe()->except(['logo', 'exhibitions']));

        $this->syncLogo($request, $sponsor);
        $sponsor->exhibitions()->sync($request->input('exhibitions', []));

        return $this->redirectWithSuccess('admin.sponsors.index', __('Sponsor updated.'));
    }

    public function destroy(Sponsor $sponsor): RedirectResponse
    {
        // Ad slots point at the sponsor with nullOnDelete, so removing one
        // leaves its banners running as unattributed house ads rather than
        // silently taking them off every page.
        $sponsor->delete();

        return $this->redirectWithSuccess('admin.sponsors.index', __('Sponsor removed.'));
    }

    private function syncLogo(SponsorRequest $request, Sponsor $sponsor): void
    {
        if ($request->hasFile('logo')) {
            // singleFile() on the collection replaces and deletes the old one.
            $sponsor->addMediaFromRequest('logo')->toMediaCollection(Sponsor::LOGO_COLLECTION);
        }
    }

    /**
     * @return array<int, string>
     */
    private function exhibitionOptions(): array
    {
        return Exhibition::query()
            ->orderByDesc('submission_start_at')
            ->pluck('title', 'id')
            ->all();
    }
}
