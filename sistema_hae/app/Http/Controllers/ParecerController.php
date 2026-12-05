<?php

namespace App\Http\Controllers;

use App\Models\Haes;
use App\Models\Parecer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ParecerController extends Controller
{
    public function store(Request $request, $hae_id)
    {
        $dados = $request->validate(['comentario' => ['required', 'string', 'max:10000']]);
        $usuario = $request->user();
        $parecer = DB::transaction(function () use ($hae_id, $usuario, $dados) {
            $hae = Haes::lockForUpdate()->findOrFail($hae_id);
            $coordenador = $usuario->role === User::ROLE_COORDENADOR;
            abort_unless(($coordenador && $usuario->curso === $hae->curso)
                || $hae->relatores()->whereKey($usuario->id)->exists(), 403);

            return Parecer::firstOrCreate(['hae_id' => $hae->id, 'user_id' => $usuario->id], [
                'comentario' => $dados['comentario'], 'tipo' => $coordenador ? 'coordenador' : 'relator',
            ]);
        }, 3);

        return $parecer->wasRecentlyCreated
            ? back()->with('sucesso', 'Parecer enviado!')
            : back()->with('erro', 'Você já enviou um parecer.');
    }
}
