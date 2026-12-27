<?php

namespace App\Http\Controllers\Motorista;

use App\Http\Controllers\Controller;
use App\Models\ContatoConfiancaMotorista;
use App\Models\Motorista;
use App\Support\PerfilLogado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Contatos de confiança da Central de Segurança: as pessoas para quem o
 * motorista manda a corrida e a localização.
 */
class ContatoConfiancaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $motorista = $this->motorista($request);

        return response()->json([
            'limite' => ContatoConfiancaMotorista::LIMITE,
            'data' => $motorista->contatosDeConfianca()->orderBy('nome')->get()->map(fn (ContatoConfiancaMotorista $contato) => $this->formatar($contato))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $motorista = $this->motorista($request);

        $dados = $request->validate([
            'nome' => ['required', 'string', 'min:2', 'max:80'],
            'telefone' => ['required', 'string', 'max:30'],
        ]);

        // só os dígitos: o app monta o link do SMS e do WhatsApp a partir deles
        $telefone = preg_replace('/\D+/', '', $dados['telefone']) ?? '';

        if (strlen($telefone) < 10 || strlen($telefone) > 13) {
            return response()->json(['message' => 'Informe o telefone com DDD.', 'errors' => ['telefone' => ['Informe o telefone com DDD.']]], 422);
        }

        if ($motorista->contatosDeConfianca()->count() >= ContatoConfiancaMotorista::LIMITE) {
            return response()->json(['message' => 'Você pode ter até '.ContatoConfiancaMotorista::LIMITE.' contatos de confiança.'], 422);
        }

        if ($motorista->contatosDeConfianca()->where('telefone', $telefone)->exists()) {
            return response()->json(['message' => 'Este telefone já está nos seus contatos de confiança.', 'errors' => ['telefone' => ['Este telefone já está nos seus contatos de confiança.']]], 422);
        }

        $contato = $motorista->contatosDeConfianca()->create([
            'nome' => trim($dados['nome']),
            'telefone' => $telefone,
        ]);

        return response()->json($this->formatar($contato), 201);
    }

    public function destroy(Request $request, int $contato): JsonResponse
    {
        $motorista = $this->motorista($request);

        $motorista->contatosDeConfianca()->whereKey($contato)->firstOrFail()->delete();

        return response()->json(['message' => 'Contato removido.']);
    }

    private function motorista(Request $request): Motorista
    {
        $motorista = PerfilLogado::motorista($request);
        abort_if($motorista === null, 403, 'Acesso restrito a motoristas.');

        return $motorista;
    }

    private function formatar(ContatoConfiancaMotorista $contato): array
    {
        return [
            'id' => $contato->id,
            'nome' => $contato->nome,
            'telefone' => $contato->telefone,
        ];
    }
}
