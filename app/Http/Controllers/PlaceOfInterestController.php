<?php

namespace App\Http\Controllers;

use App\Models\PlaceOfInterest;
use App\Models\Region;
use App\Models\Religion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PlaceOfInterestController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'region' => ['nullable', 'integer', 'exists:regions,id'],
            'type' => ['nullable', 'in:poi,speaker'],
            'status' => ['nullable', 'in:live,draft'],
        ]);

        $places = PlaceOfInterest::query()
            ->with(['regions:id,title', 'religion:id,name'])
            ->when($filters['search'] ?? null, function ($query, $search) {
                // Match entries containing any of the search words, so
                // "Cathy Lightowler" also finds "Catherine Lightowler".
                $words = preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY);

                $query->where(function ($query) use ($words) {
                    foreach ($words as $word) {
                        $query->orWhere('name', 'like', "%{$word}%")
                            ->orWhere('contact_name', 'like', "%{$word}%")
                            ->orWhere('organisation_email', 'like', "%{$word}%")
                            ->orWhere('personal_email', 'like', "%{$word}%")
                            ->orWhereHas('religion', fn ($query) => $query->where('name', 'like', "%{$word}%"));
                    }
                });
            })
            ->when($filters['region'] ?? null, function ($query, $region) {
                $query->whereHas('regions', fn ($query) => $query->whereKey($region));
            })
            ->when($filters['type'] ?? null, function ($query, $type) {
                $query->where($type === 'poi' ? 'is_place_of_interest' : 'is_school_speaker', true);
            })
            ->when($filters['status'] ?? null, function ($query, $status) {
                $query->where('do_not_list', $status === 'draft');
            })
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Places/Index', [
            'places' => $places,
            'regions' => Region::query()->orderBy('title')->get(['id', 'title']),
            'religions' => Religion::query()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'search' => $filters['search'] ?? '',
                'region' => $filters['region'] ?? '',
                'type' => $filters['type'] ?? '',
                'status' => $filters['status'] ?? '',
            ],
            'draftCount' => PlaceOfInterest::query()->where('do_not_list', true)->count(),
        ]);
    }

    public function create(): Response
    {
        return $this->renderForm(null);
    }

    public function edit(PlaceOfInterest $place): Response
    {
        return $this->renderForm($place->load('regions:id'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatePlace($request);
        $regionIds = $data['region_ids'];
        unset($data['region_ids']);

        $place = PlaceOfInterest::create($data);
        $place->regions()->sync($regionIds);

        return redirect()->to($this->listUrl($request->input('return_to')), 303)
            ->with('success', "{$place->name} has been added.");
    }

    public function update(Request $request, PlaceOfInterest $place): RedirectResponse
    {
        $data = $this->validatePlace($request);
        $regionIds = $data['region_ids'];
        unset($data['region_ids']);

        $place->update($data);
        $place->regions()->sync($regionIds);

        return redirect()->to($this->listUrl($request->input('return_to')), 303)
            ->with('success', "{$place->name} has been saved.");
    }

    public function updateLive(Request $request, PlaceOfInterest $place): RedirectResponse
    {
        $data = $request->validate([
            'live' => ['required', 'boolean'],
        ]);

        $place->update(['do_not_list' => ! $data['live']]);

        return back(303)->with('success', $data['live']
            ? "{$place->name} is now live."
            : "{$place->name} has been moved to drafts.");
    }

    public function destroy(PlaceOfInterest $place): RedirectResponse
    {
        $place->regions()->detach();
        $place->delete();

        return back(303)->with('success', 'RE Hub entry deleted.');
    }

    private function renderForm(?PlaceOfInterest $place): Response
    {
        return Inertia::render('Places/Edit', [
            'place' => $place ? array_merge($place->only([
                'id', 'name', 'is_place_of_interest', 'is_school_speaker', 'religion_id', 'contact_name',
                'organisation_email', 'personal_email', 'phone', 'website', 'last_training',
                'charge_to_speak', 'notes', 'do_not_list', 'spreadsheet_status',
            ]), ['region_ids' => $place->regions->pluck('id')->all()]) : null,
            'regions' => Region::query()->orderBy('title')->get(['id', 'title']),
            'religions' => Religion::query()->orderBy('name')->get(['id', 'name']),
            'returnTo' => $this->listUrl(url()->previous()),
        ]);
    }

    /**
     * Send people back to the RE Hubs list they came from (keeping its
     * search and filters), never to another page or site.
     */
    private function listUrl(?string $url): string
    {
        $index = route('places.index');

        return is_string($url) && ($url === $index || str_starts_with($url, $index . '?'))
            ? $url
            : $index;
    }

    private function validatePlace(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'is_place_of_interest' => ['required', 'boolean'],
            'is_school_speaker' => ['required', 'boolean'],
            'religion_id' => ['nullable', 'integer', 'exists:religions,id'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'organisation_email' => ['nullable', 'email', 'max:255'],
            'personal_email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'last_training' => ['nullable', 'string', 'max:255'],
            'charge_to_speak' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'do_not_list' => ['required', 'boolean'],
            'region_ids' => ['required', 'array', 'min:1'],
            'region_ids.*' => ['integer', 'exists:regions,id'],
        ]);

        if (! $data['is_place_of_interest'] && ! $data['is_school_speaker']) {
            throw ValidationException::withMessages([
                'is_place_of_interest' => 'Select at least one entry type.',
            ]);
        }

        return $data;
    }
}
