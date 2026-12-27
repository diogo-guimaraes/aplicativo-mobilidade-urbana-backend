<?php

namespace App\Http\Controllers\Corrida;

use App\Http\Controllers\Controller;
use App\Models\ChamadoAjuda;
use App\Models\Corrida;
use App\Models\CorridaAudio;
use App\Models\Gestor;
use App\Support\PerfilLogado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Áudio da corrida (Central de Segurança). O app do motorista envia a gravação
 * em trechos; a gestão ouve pelo ticket de ajuda ligado à corrida.
 */
class CorridaAudioController extends Controller
{
    // o que o gravador do celular produz (m4a/mp4 no Android e no iOS)
    private const TIPOS = [
        'm4a' => 'audio/mp4',
        'mp4' => 'audio/mp4',
        'aac' => 'audio/aac',
        '3gp' => 'audio/3gpp',
        'webm' => 'audio/webm',
        'ogg' => 'audio/ogg',
        'mp3' => 'audio/mpeg',
    ];

    // o último trecho chega logo depois de finalizar a corrida
    private const JANELA_APOS_FINALIZAR_MINUTOS = 30;

    public function store(Request $request, int $corrida): JsonResponse
    {
        $motorista = PerfilLogado::motorista($request);
        abort_if($motorista === null, 403, 'Acesso restrito a motoristas.');

        $dados = $request->validate([
            'audio' => ['required', 'file', 'max:20480', 'extensions:'.implode(',', array_keys(self::TIPOS))],
            'sequencia' => ['required', 'integer', 'min:1', 'max:5000'],
            'duracao_segundos' => ['nullable', 'integer', 'min:0', 'max:3600'],
            'gravado_em' => ['nullable', 'date'],
        ]);

        $registro = Corrida::query()->whereKey($corrida)->where('motorista_id', $motorista->id)->first();
        abort_if($registro === null, 404, 'Corrida não encontrada.');

        $emCurso = in_array($registro->status_corrida, ['aceita', 'motorista_chegou', 'em_andamento'], true);
        $acabouDeFinalizar = $registro->status_corrida === 'finalizada'
            && $registro->tempo_final !== null
            && $registro->tempo_final->gt(now()->subMinutes(self::JANELA_APOS_FINALIZAR_MINUTOS));

        if (! $emCurso && ! $acabouDeFinalizar) {
            return response()->json(['message' => 'Esta corrida não está mais em andamento.'], 409);
        }

        // reenvio do mesmo trecho (a rede caiu depois do envio): não duplica
        $existente = CorridaAudio::query()->where('corrida_id', $registro->id)->where('sequencia', $dados['sequencia'])->first();

        if ($existente !== null) {
            return response()->json(['id' => $existente->id, 'sequencia' => $existente->sequencia], 200);
        }

        $arquivo = $request->file('audio');
        $extensao = strtolower($arquivo->getClientOriginalExtension());
        $nome = sprintf('%04d.%s', $dados['sequencia'], $extensao);
        $caminho = Storage::disk(CorridaAudio::DISCO)->putFileAs((string) $registro->id, $arquivo, $nome);

        $audio = CorridaAudio::query()->create([
            'corrida_id' => $registro->id,
            'motorista_id' => $motorista->id,
            'sequencia' => $dados['sequencia'],
            'caminho' => $caminho,
            'mime_type' => self::TIPOS[$extensao],
            'tamanho_bytes' => (int) $arquivo->getSize(),
            'duracao_segundos' => $dados['duracao_segundos'] ?? null,
            'gravado_em' => $dados['gravado_em'] ?? now(),
        ]);

        return response()->json(['id' => $audio->id, 'sequencia' => $audio->sequencia], 201);
    }

    public function indexTicket(Request $request, ChamadoAjuda $ticket): JsonResponse
    {
        $corrida = $this->corridaDoTicket($request, $ticket);

        $audios = CorridaAudio::query()->where('corrida_id', $corrida->id)->orderBy('sequencia')->get();

        return response()->json([
            'corrida' => ['id' => $corrida->id, 'codigo_corrida' => $corrida->codigo_corrida],
            'duracao_total_segundos' => (int) $audios->sum('duracao_segundos'),
            'data' => $audios->map(fn (CorridaAudio $audio) => $audio->paraGestao($ticket->id))->values(),
        ]);
    }

    public function arquivoTicket(Request $request, ChamadoAjuda $ticket, int $audio): BinaryFileResponse
    {
        $corrida = $this->corridaDoTicket($request, $ticket);

        $registro = CorridaAudio::query()->where('corrida_id', $corrida->id)->whereKey($audio)->first();
        $disco = Storage::disk(CorridaAudio::DISCO);
        abort_unless($registro !== null && $disco->exists($registro->caminho), 404, 'Áudio não encontrado.');

        return response()->file($disco->path($registro->caminho), [
            'Content-Type' => $registro->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function corridaDoTicket(Request $request, ChamadoAjuda $ticket): Corrida
    {
        $gestor = $request->user();
        abort_unless($gestor instanceof Gestor && $gestor->podeAcessarTicket($ticket), 404);

        $corrida = $ticket->corrida;
        abort_unless($corrida, 404, 'Este ticket não possui uma corrida vinculada.');

        return $corrida;
    }
}
