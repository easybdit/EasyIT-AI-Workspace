<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Provider;
use App\Services\ProviderFactory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Throwable;

class ProviderController extends Controller
{
    public function index()
    {
        return Inertia::render('Admin/Providers', [
            'providers' => Provider::orderBy('name')->get()->map(fn (Provider $p) => [
                'id' => $p->id, 'name' => $p->name, 'driver' => $p->driver, 'url' => $p->url,
                'key' => $p->maskedKey(), 'default_model' => $p->default_model, 'models' => $p->models ?? [],
                'embedding_model' => $p->embedding_model, 'enabled' => $p->enabled,
            ]),
            'drivers' => Provider::DRIVERS,
        ]);
    }

    public function store(Request $request)
    {
        $provider = Provider::create($this->validated($request));
        AuditLog::record('provider.created', $provider->name, ['driver' => $provider->driver]);

        return back()->with('success', 'Provider added.');
    }

    public function update(Request $request, Provider $provider)
    {
        $data = $this->validated($request, $provider);
        if (($data['api_key'] ?? '') === '') {
            unset($data['api_key']);
        }
        $provider->update($data);
        AuditLog::record('provider.updated', $provider->name, ['key_changed' => isset($data['api_key'])]);

        return back()->with('success', 'Provider saved.');
    }

    public function destroy(Provider $provider)
    {
        AuditLog::record('provider.deleted', $provider->name);
        $provider->delete();

        return back();
    }

    public function test(Provider $provider, ProviderFactory $factory)
    {
        try {
            $driver = $factory->make($provider);
            $models = rescue(fn () => $driver->models(), [], false);
            $reply = $factory->make($provider)->maxTokens(20)->chat([['role' => 'user', 'content' => 'Reply with the word OK.']]);

            return response()->json(['ok' => true, 'reply' => mb_substr($reply->getContent(), 0, 200), 'models' => array_slice(array_values((array) $models), 0, 200)]);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'error' => mb_substr($e->getMessage(), 0, 400)], 422);
        }
    }

    protected function validated(Request $request, ?Provider $provider = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'driver' => ['required', Rule::in(Provider::DRIVERS)],
            'url' => ['nullable', 'url', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'default_model' => ['nullable', 'string', 'max:200'],
            'models' => ['nullable', 'array'],
            'models.*' => ['string', 'max:200'],
            'embedding_model' => ['nullable', 'string', 'max:200'],
            'enabled' => ['boolean'],
        ]);
        if ($data['driver'] === 'custom' && empty($data['url'])) {
            abort(422, 'A custom provider needs its URL.');
        }
        $data['models'] = array_values(array_unique(array_filter(array_map('trim', $data['models'] ?? []))));

        return $data;
    }
}
