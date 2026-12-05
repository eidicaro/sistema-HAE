<?php

namespace App\Http\Controllers;

use App\Models\Semestres;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SemestresController extends Controller
{
    // Listar semestres
    public function index()
    {
        $semestres = Semestres::orderBy('id', 'desc')->get();
        $user = auth()->user();

        return view('semestres', compact('semestres', 'user'));
    }

    // Criar semestre
    public function store(Request $request)
    {
        $request->validate([
            'edital_referencia' => ['nullable', 'string', 'max:255'],
            'nome' => ['required', 'string', 'max:255'],
            'data_inicio' => 'required|date',
            'data_fim' => 'required|date|after_or_equal:data_inicio',
        ]);

        Semestres::create([
            'nome' => $request->nome,
            'data_inicio' => $request->data_inicio,
            'data_fim' => $request->data_fim,
            'ativo' => false,
            'edital_referencia' => $request->input('edital_referencia'),
        ]);

        return back()->with('success', 'Semestre criado com sucesso!');
    }

    public function edital(Request $request, Semestres $semestre)
    {
        $semestre->update($request->validate(['edital_referencia' => ['present', 'nullable', 'string', 'max:255']]));

        return back()->with('success', 'Referência atualizada para novas propostas.');
    }

    // Ativar semestre
    public function ativar($id)
    {
        DB::transaction(function () use ($id): void {
            Semestres::query()->orderBy('id')->lockForUpdate()->get();
            Semestres::findOrFail($id);

            Semestres::where('ativo', true)->update(['ativo' => false]);
            Semestres::whereKey($id)->update(['ativo' => true]);
        });

        return back()->with('success', 'Semestre ativado!');
    }
}
