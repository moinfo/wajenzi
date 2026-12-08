<?php

namespace App\Http\Controllers;

use App\Models\ArtisanType;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Artisans and artisan types. An artisan is a supplier flagged is_artisan, with
 * the type's name kept in trade_skill.
 */
class LaborSettingController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:Labor Settings');
    }

    public function index()
    {
        return view('labor.settings.index')->with([
            'artisans' => Supplier::artisans()->orderBy('name')->get(),
            'types' => ArtisanType::orderBy('name')->get(),
        ]);
    }

    public function storeArtisan(Request $request, $id = null)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'trade_skill' => ['required', Rule::exists('artisan_types', 'name')],
            'phone' => 'required|string|max:30',
        ]);

        if ($id) {
            Supplier::artisans()->findOrFail($id)->update($data);
        } else {
            $artisan = new Supplier($data + ['is_artisan' => 1, 'supplier_type' => 'INDIRECT']);
            $artisan->vrn = ''; // required by the table, artisans have none
            $artisan->save();
        }

        $this->notify($id ? 'Artisan updated' : 'Artisan added', 'Success', 'success');

        return back();
    }

    public function storeType(Request $request, $id = null)
    {
        $data = $request->validate([
            'type_name' => ['required', 'string', 'max:100', Rule::unique('artisan_types', 'name')->ignore($id)],
        ]);

        DB::transaction(function () use ($data, $id) {
            if (!$id) {
                ArtisanType::create(['name' => $data['type_name']]);
                return;
            }

            // Artisans carry the type by name, so a rename has to follow them
            $type = ArtisanType::findOrFail($id);
            Supplier::artisans()->where('trade_skill', $type->name)->update(['trade_skill' => $data['type_name']]);
            $type->update(['name' => $data['type_name']]);
        });

        $this->notify($id ? 'Artisan type updated' : 'Artisan type added', 'Success', 'success');

        return back();
    }

    public function destroyType($id)
    {
        $type = ArtisanType::findOrFail($id);

        if (Supplier::artisans()->where('trade_skill', $type->name)->exists()) {
            return back()->withErrors(['type_name' => "\"{$type->name}\" is used by an artisan and cannot be deleted."]);
        }

        $type->delete();
        $this->notify('Artisan type deleted', 'Success', 'success');

        return back();
    }
}
