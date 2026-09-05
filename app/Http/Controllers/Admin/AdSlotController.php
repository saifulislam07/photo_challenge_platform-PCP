<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\AdPosition;
use App\Enums\AdType;
use App\Http\Controllers\Admin\Concerns\HasDataTable;
use App\Http\Requests\Admin\AdSlotRequest;
use App\Models\AdSlot;
use App\Models\Sponsor;
use App\Services\AdService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Ad slots: what runs where, and how it has performed.
 *
 * Behind ads.manage rather than the broader sponsors.manage, because ad_code
 * is raw markup injected into every public page in its position -- a higher
 * bar than recording who is paying for it.
 */
class AdSlotController extends AdminController
{
    use HasDataTable;

    public function __construct(private readonly AdService $ads) {}

    public function index(): View
    {
        return view('admin::pages.ad-slots.index', [
            'slots' => $this->paginateDataTable(
                AdSlot::query()->with('sponsor'),
                searchable: ['name'],
                sortable: ['name', 'position', 'impressions', 'clicks', 'created_at'],
                defaultSort: 'position',
                defaultDirection: 'asc',
            ),
            'positions' => AdPosition::options(),
        ]);
    }

    public function create(): View
    {
        return view('admin::pages.ad-slots.create', $this->formData(null));
    }

    public function store(AdSlotRequest $request): RedirectResponse
    {
        $slot = AdSlot::query()->create($request->safe()->except('banner'));

        $this->syncBanner($request, $slot);
        $this->ads->flushChoices();

        return $this->redirectWithSuccess('admin.ad-slots.index', __('Ad slot created.'));
    }

    public function edit(AdSlot $adSlot): View
    {
        return view('admin::pages.ad-slots.edit', $this->formData($adSlot));
    }

    public function update(AdSlotRequest $request, AdSlot $adSlot): RedirectResponse
    {
        $adSlot->update($request->safe()->except('banner'));

        $this->syncBanner($request, $adSlot);

        // Without this the admin's own change would not show for up to a
        // minute, which reads as a broken save rather than a cache.
        $this->ads->flushChoices();

        return $this->redirectWithSuccess('admin.ad-slots.index', __('Ad slot updated.'));
    }

    public function destroy(AdSlot $adSlot): RedirectResponse
    {
        $adSlot->delete();
        $this->ads->flushChoices();

        return $this->redirectWithSuccess('admin.ad-slots.index', __('Ad slot removed.'));
    }

    private function syncBanner(AdSlotRequest $request, AdSlot $slot): void
    {
        if ($request->hasFile('banner')) {
            $slot->addMediaFromRequest('banner')->toMediaCollection(AdSlot::BANNER_COLLECTION);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?AdSlot $slot): array
    {
        return [
            'slot' => $slot,
            'positions' => AdPosition::options(),
            'types' => AdType::options(),
            'sponsors' => Sponsor::query()->active()->orderBy('name')->pluck('name', 'id')->all(),
        ];
    }
}
