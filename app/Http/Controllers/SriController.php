<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Sri\AccessKey;
use App\Services\Sri\Ruc;
use App\Services\Sri\SriClient;
use App\Services\Sri\SriException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * JSON endpoints behind the "Consultar SRI" dialog.
 */
class SriController extends Controller
{
    public function __construct(private readonly SriClient $sri) {}

    /**
     * Look up a RUC in the SRI register (preview before saving it).
     */
    public function taxpayer(Request $request): JsonResponse
    {
        $ruc = $this->validRuc($request);

        try {
            return response()->json(['taxpayer' => $this->sri->taxpayer($ruc)]);
        } catch (SriException $e) {
            return $this->failure($e);
        }
    }

    /**
     * Register the user's own RUC (done once; can be changed later).
     */
    public function saveRuc(Request $request): JsonResponse
    {
        $ruc = $this->validRuc($request);

        try {
            $taxpayer = $this->sri->taxpayer($ruc);
        } catch (SriException $e) {
            return $this->failure($e);
        }

        $this->user($request)->update(['ruc' => $ruc, 'ruc_data' => $taxpayer]);

        return response()->json(['ruc' => $ruc, 'taxpayer' => $taxpayer]);
    }

    public function forgetRuc(Request $request): JsonResponse
    {
        $this->user($request)->update(['ruc' => null, 'ruc_data' => null]);

        return response()->json(['ruc' => null]);
    }

    /**
     * Authorization and detail of an invoice by its 49-digit access key.
     */
    public function document(Request $request): JsonResponse
    {
        $user = $this->user($request);

        if ($user->ruc === null) {
            return response()->json(['message' => 'Primero registra tu RUC.'], 422);
        }

        $request->validate(
            ['clave_acceso' => ['required', 'string', 'max:80']],
            ['clave_acceso.required' => 'Ingresa la clave de acceso.'],
        );

        $key = AccessKey::tryParse((string) $request->input('clave_acceso'));

        if ($key === null) {
            throw ValidationException::withMessages([
                'clave_acceso' => 'La clave de acceso no es válida: debe tener 49 dígitos y su dígito verificador debe cuadrar. Revisa que esté completa.',
            ]);
        }

        try {
            $document = $this->sri->document($key);
        } catch (SriException $e) {
            return $this->failure($e, ['access_key' => $key->toArray()]);
        }

        $document['buyer']['matches_user'] = Ruc::matchesIdentification($user->ruc, $document['buyer']['identification'] ?? null);

        return response()->json(['document' => $document]);
    }

    private function validRuc(Request $request): string
    {
        $request->validate(['ruc' => ['required', 'string', 'max:20']], ['ruc.required' => 'Ingresa el RUC.']);

        $ruc = Ruc::normalize((string) $request->input('ruc'));

        if (! Ruc::isValidFormat($ruc)) {
            throw ValidationException::withMessages([
                'ruc' => 'El RUC debe tener 13 dígitos, empezar con un código de provincia válido y terminar en 001 o similar.',
            ]);
        }

        return $ruc;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function failure(SriException $e, array $extra = []): JsonResponse
    {
        return response()->json(['message' => $e->getMessage(), ...$extra], 422);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
