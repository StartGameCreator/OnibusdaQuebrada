<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Administration\Services\IntegrationSettings;
use App\Domains\Administration\Support\Brand;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Media\Services\WebpConverter;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Logo do site central e da tela "Entrar com Daquebrada". Só o superadmin; toda troca vai para a auditoria. */
class BrandSettingsController extends Controller
{
    public function __construct(private readonly IntegrationSettings $settings, private readonly AuditLogger $audit) {}

    private function guard(Request $r): void
    {
        abort_unless($r->user()->hasRole(RoleSlug::SuperAdmin), 403, 'Só o superadministrador troca a logo.');
    }

    /** GET /admin/brand */
    public function show(Request $r): JsonResponse
    {
        $this->guard($r);

        return response()->json(['data' => Brand::toArray()]);
    }

    /** POST /admin/brand {logo?: imagem, show_name?: bool} */
    public function update(Request $r, WebpConverter $converter): JsonResponse
    {
        $this->guard($r);
        $data = $r->validate([
            'logo' => ['required_without:show_name', 'file', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
            'show_name' => ['sometimes', 'boolean'],
        ], ['logo.mimes' => 'Envie a logo em PNG, JPG ou WebP.', 'logo.max' => 'A logo pode ter até 5 MB.']);

        $values = [];
        $old = Brand::path();
        if (isset($data['logo'])) {
            try {
                $files = $converter->convert($data['logo']->getRealPath(), [512], 88, 64)['files'];
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(['logo' => $e->getMessage()]);
            }
            $values['brand_logo_path'] = 'brand/'.Str::uuid().'.webp';
            Brand::disk()->put($values['brand_logo_path'], reset($files), 'public');
        }
        if (array_key_exists('show_name', $data)) {
            $values['brand_show_name'] = $r->boolean('show_name') ? '1' : '0';
        }

        $changed = $this->settings->save($values, [], $r->user()->id);
        if (isset($values['brand_logo_path']) && $old) {
            Brand::disk()->delete($old);
        }
        $this->audit->log('brand.updated', null, ['keys' => $changed]);

        return $this->show($r);
    }

    /** DELETE /admin/brand/logo — volta à logo padrão do site */
    public function destroyLogo(Request $r): JsonResponse
    {
        $this->guard($r);
        $old = Brand::path();
        $this->settings->save([], ['brand_logo_path'], $r->user()->id);
        if ($old) {
            Brand::disk()->delete($old);
            $this->audit->log('brand.updated', null, ['cleared' => ['brand_logo_path']]);
        }

        return $this->show($r);
    }
}
