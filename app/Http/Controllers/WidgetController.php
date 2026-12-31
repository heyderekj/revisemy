<?php

namespace App\Http\Controllers;

use App\Models\Widget;
use App\Services\BrowserWorkspace;
use App\Services\Capture\CaptureSettleScript;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Vite;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Getting a feedback widget for a site, and the two scripts it runs there.
 */
class WidgetController extends Controller
{
    public function __construct(protected BrowserWorkspace $browser) {}

    public function index(): View
    {
        $workspace = $this->browser->user()?->workspace;

        return view('widget', [
            'widgets' => $workspace?->widgets()->with('review')->latest('id')->get() ?? collect(),
            'hasWorkspace' => $workspace !== null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['hosts' => ['required', 'string', 'max:1000']], ['hosts.required' => 'Add your site’s address.']);
        $hosts = Widget::hostsFrom($request->string('hosts')->toString());

        if (! $hosts) {
            throw ValidationException::withMessages(['hosts' => 'Use an address like example.com. Separate more than one with commas.']);
        }

        if (count($hosts) > Widget::MAX_HOSTS) {
            throw ValidationException::withMessages(['hosts' => 'Keep it to '.Widget::MAX_HOSTS.' addresses.']);
        }

        try {
            $workspace = $this->browser->userOrNew($request)->workspace;
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['hosts' => $e->getMessage()]);
        }

        if (! $workspace->widgets()->get()->contains(fn (Widget $widget) => $widget->hosts === $hosts)) {
            $workspace->widgets()->create(['hosts' => $hosts]);
        }

        return redirect()->to(route('widget').'#yours');
    }

    /** The reviews it made stay; only the widget goes. */
    public function destroy(Widget $widget): RedirectResponse
    {
        abort_unless($widget->workspace_id === $this->browser->user()?->workspace_id, 404);

        $widget->delete();

        return redirect()->route('widget');
    }

    /** The widget itself, on every page of the site: kept small. */
    public function script(): Response
    {
        return $this->javascript(Vite::content('resources/js/widget.js'));
    }

    /** What takes the picture, loaded once somebody opens the widget. */
    public function picture(): Response
    {
        return $this->javascript(
            Vite::content('resources/js/widget-picture.js')
            .";window.__reviseMyWidget.elements=()=>\n".CaptureSettleScript::collector().';',
        );
    }

    /** ReviseMy's type, for the widget: a browser wants leave to use it on another site. */
    public function font(string $weight): BinaryFileResponse
    {
        return response()->file(public_path("fonts/figtree-latin-{$weight}.woff2"), [
            'Content-Type' => 'font/woff2',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'Access-Control-Allow-Origin' => '*',
            'Cross-Origin-Resource-Policy' => 'cross-origin',
        ]);
    }

    /**
     * Wrapped, because these run as plain scripts in someone else's page and
     * the build's short names would land among theirs.
     */
    protected function javascript(string $code): Response
    {
        return response("(()=>{{$code}\n})();", headers: [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
            'Access-Control-Allow-Origin' => '*',
            'Cross-Origin-Resource-Policy' => 'cross-origin',
        ]);
    }
}
