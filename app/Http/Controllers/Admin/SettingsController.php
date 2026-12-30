<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Provider;
use App\Models\Team;
use App\Support\ModelLabels;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** White-label branding, spend limits, model access per role and privacy. */
class SettingsController extends Controller
{
    public function edit(Request $request)
    {
        $team = $request->user()->currentTeam;

        return Inertia::render('Admin/Settings', [
            'team' => ['name' => $team->name],
            'settings' => array_replace_recursive(Team::DEFAULT_SETTINGS, $team->settings ?? []),
            'providers' => Provider::where('enabled', true)->get()->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'models' => $p->modelList(),
                'labels' => collect($p->modelList())->map(fn ($m) => ['key' => "{$p->id}:{$m}", 'model' => $m] + ModelLabels::for($p, $m, $team) + ['auto' => ModelLabels::auto($p, $m)])->values()]),
            'badges' => ModelLabels::BADGES,
        ]);
    }

    public function update(Request $request)
    {
        $team = $request->user()->currentTeam;
        $data = $request->validate([
            'team_name' => ['required', 'string', 'max:120'],
            'brand.name' => ['nullable', 'string', 'max:60'],
            'brand.primary_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'brand.login_text' => ['nullable', 'string', 'max:300'],
            'brand.footer_text' => ['nullable', 'string', 'max:200'],
            'limits.team_monthly_usd' => ['nullable', 'numeric', 'min:0'],
            'limits.user_monthly_usd' => ['nullable', 'numeric', 'min:0'],
            'limits.fallback_provider_id' => ['nullable', 'integer'],
            'limits.fallback_model' => ['nullable', 'string', 'max:200'],
            'privacy.store_message_text' => ['boolean'],
            'models_by_role' => ['nullable', 'array'],
            'models_by_role.*' => ['array'],
            'models_by_role.*.*' => ['string', 'max:250'],
            'logo' => ['nullable', 'image', 'max:1024'],
            'signup.require_approval' => ['boolean'],
            'model_labels' => ['nullable', 'array'],
            'model_labels.*.key' => ['required', 'string', 'max:250'],
            'model_labels.*.label' => ['nullable', 'string', 'max:60'],
            'model_labels.*.badges' => ['nullable', 'string', 'max:200'],
        ]);
        if (! empty($data['limits']['fallback_provider_id'])) {
            Provider::findOrFail($data['limits']['fallback_provider_id']);
        }

        $settings = $team->settings ?? [];
        $settings['brand'] = array_merge($settings['brand'] ?? [], $data['brand'] ?? []);
        $settings['limits'] = $data['limits'] ?? [];
        $settings['privacy'] = $data['privacy'] ?? ['store_message_text' => true];
        $settings['models_by_role'] = $data['models_by_role'] ?? [];
        $settings['signup'] = ['require_approval' => (bool) ($data['signup']['require_approval'] ?? false)];
        if (array_key_exists('model_labels', $data)) {
            // The page sends only models whose name or badges the admin changed; badges come as "fast,bangla".
            $settings['model_labels'] = collect($data['model_labels'] ?? [])->mapWithKeys(fn ($l) => [$l['key'] => [
                'label' => trim((string) ($l['label'] ?? '')),
                'badges' => array_values(array_intersect(array_filter(explode(',', (string) ($l['badges'] ?? ''))), ModelLabels::BADGES)),
            ]])->all();
        }
        if ($request->hasFile('logo')) {
            $settings['brand']['logo_path'] = $request->file('logo')->store("brand/{$team->id}", 'public');
        }
        if ($request->boolean('remove_logo')) {
            $settings['brand']['logo_path'] = null;
        }
        $team->update(['name' => $data['team_name'], 'settings' => $settings]);
        AuditLog::record('settings.updated', null, ['keys' => array_keys($data)]);

        return back()->with('success', 'Settings saved.');
    }
}
