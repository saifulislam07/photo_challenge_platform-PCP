<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HasDataTable;
use App\Http\Requests\Admin\UploadCalendarRequest;
use App\Models\UploadCalendar;
use App\Support\Admin\PointsSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Challenge periods: when uploads are open, and what a day is worth.
 *
 * Deleting a window does not touch the uploads made during it -- the foreign
 * key is nullOnDelete, so the photos and their ledger entries survive. Removing
 * a period from the schedule must not rewrite what members already earned.
 */
class UploadCalendarController extends AdminController
{
    use HasDataTable;

    public function index(Request $request): View
    {
        $calendars = $this->paginateDataTable(
            UploadCalendar::query()->withCount('photoUploads'),
            searchable: ['title'],
            sortable: ['title', 'starts_on', 'ends_on', 'is_active'],
            defaultSort: 'starts_on',
            defaultDirection: 'desc',
        );

        return view('admin::pages.upload-calendars.index', [
            'calendars' => $calendars,
        ] + $this->formData());
    }

    public function create(): View
    {
        return view('admin::pages.upload-calendars.create', $this->formData());
    }

    public function store(UploadCalendarRequest $request): RedirectResponse
    {
        UploadCalendar::query()->create($this->attributes($request));

        return $this->redirectWithSuccess('admin.upload-calendars.index', __('Challenge period created.'));
    }

    public function edit(UploadCalendar $uploadCalendar): View
    {
        return view('admin::pages.upload-calendars.edit', [
            'calendar' => $uploadCalendar,
        ] + $this->formData());
    }

    public function update(UploadCalendarRequest $request, UploadCalendar $uploadCalendar): RedirectResponse
    {
        $uploadCalendar->update($this->attributes($request));

        return $this->redirectWithSuccess('admin.upload-calendars.index', __('Challenge period updated.'));
    }

    public function destroy(UploadCalendar $uploadCalendar): RedirectResponse
    {
        $uploadCalendar->delete();

        return $this->redirectWithSuccess('admin.upload-calendars.index', __('Challenge period deleted.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        // Shown as the placeholder on the two point fields, so an admin can
        // see what "leave blank" will actually award before they save.
        return ['defaults' => PointsSettings::defaults()];
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(UploadCalendarRequest $request): array
    {
        return [
            ...$request->validated(),
            // An unchecked checkbox is not submitted at all, so without this a
            // period could never be switched off again -- validated() would
            // simply not mention the field and update() would leave it true.
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
