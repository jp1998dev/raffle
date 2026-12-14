<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SpecialDrawController extends Controller
{
    public function index(): View
    {
        return $this->page();
    }

    public function show(int $id): View
    {
        return $this->page($id);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'names' => ['required', 'string', 'max:26000'],
        ]);
        $names = array_values(array_filter(
            array_map('trim', explode("\n", str_replace(["\r\n", "\r"], "\n", $data['names']))),
            fn (string $name): bool => $name !== ''
        ));
        if (count($names) === 0 || count($names) > 100) {
            throw ValidationException::withMessages(['names' => 'Enter between 1 and 100 names, one per line.']);
        }
        foreach ($names as $name) {
            if (mb_strlen($name) > 255) {
                throw ValidationException::withMessages(['names' => 'Each name must be 255 characters or fewer.']);
            }
        }

        for ($i = count($names) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$names[$i], $names[$j]] = [$names[$j], $names[$i]];
        }

        $id = DB::table('special_draws')->insertGetId([
            'title' => $data['title'],
            'operator_id' => $request->user()->id,
            'ranked_names' => json_encode($names, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('admin.special-draws.show', $id);
    }

    private function page(?int $id = null): View
    {
        $draw = $id === null ? null : DB::table('special_draws')->where('id', $id)->firstOrFail();

        return view('admin.special-draw', [
            'draw' => $draw,
            'rankedNames' => $draw === null ? [] : json_decode($draw->ranked_names, true, flags: JSON_THROW_ON_ERROR),
            'history' => DB::table('special_draws')->orderByDesc('id')->paginate(10, ['id', 'title', 'created_at']),
        ]);
    }
}
