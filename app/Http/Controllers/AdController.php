<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AdSlot;
use App\Services\AdService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Click-through for a direct sponsor banner.
 *
 * A redirect route rather than linking the sponsor's URL straight from the
 * page, because a click nobody counted is a click a sponsor will not pay for.
 * It is also the only place the destination is checked before a member is sent
 * to it.
 */
class AdController extends Controller
{
    public function __construct(private readonly AdService $ads) {}

    public function click(Request $request, AdSlot $slot): RedirectResponse
    {
        abort_unless($slot->isLive(), 404);

        $destination = $slot->link_url;

        // An admin types this, but an admin account is also the thing an
        // attacker most wants -- and an open redirect off the platform's own
        // domain is a phishing tool. Only http(s) leaves here.
        if (! is_string($destination)
            || ! in_array(parse_url($destination, PHP_URL_SCHEME), ['http', 'https'], true)) {
            abort(404);
        }

        $this->ads->recordClick($slot);

        return redirect()->away($destination);
    }
}
