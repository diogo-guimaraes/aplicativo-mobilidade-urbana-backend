<?php

namespace App\Http\Controllers\Corrida;

use App\Http\Controllers\Controller;
use App\Services\VerificacaoPinService;
use App\Support\PerfilLogado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * "Verificação com PIN" da Central de Segurança: cada pessoa (passageiro ou
 * motorista) escolhe quando quer exigir o código nas corridas dela.
 */
class VerificacaoPinController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['modo' => PerfilLogado::de($request)->pin_verificacao_modo]);
    }

    public function update(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'modo' => ['required', 'string', Rule::in(VerificacaoPinService::MODOS)],
        ]);

        $perfil = PerfilLogado::de($request);
        $perfil->forceFill(['pin_verificacao_modo' => $dados['modo']])->save();

        return response()->json(['modo' => $perfil->pin_verificacao_modo]);
    }
}
