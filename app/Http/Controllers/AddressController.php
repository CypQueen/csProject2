<?php

namespace App\Http\Controllers;

use App\Models\Address;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AddressController extends Controller
{
    public function index(Request $request)
    {
        return view('customer.addresses.index', ['addresses' => $request->user()->addresses()->orderByDesc('is_default')->get()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($request, $data) {
            if ($request->boolean('is_default') || ! $request->user()->addresses()->exists()) {
                $request->user()->addresses()->update(['is_default' => false]);
            }
            $request->user()->addresses()->create([...$data, 'is_default' => $request->boolean('is_default') || ! $request->user()->addresses()->exists()]);
        });

        return back()->with('success', __('messages.saved'));
    }

    public function update(Request $request, Address $address)
    {
        abort_unless($address->user_id === $request->user()->id, 403);
        $data = $this->validated($request);
        DB::transaction(function () use ($request, $address, $data) {
            if ($request->boolean('is_default')) {
                $request->user()->addresses()->whereKeyNot($address->id)->update(['is_default' => false]);
            }
            $address->update([...$data, 'is_default' => $request->boolean('is_default')]);
        });

        return back()->with('success', __('messages.saved'));
    }

    public function destroy(Request $request, Address $address)
    {
        abort_unless($address->user_id === $request->user()->id, 403);
        $address->delete();
        if (! $request->user()->addresses()->where('is_default', true)->exists()) {
            $request->user()->addresses()->first()?->update(['is_default' => true]);
        }

        return back()->with('success', __('messages.deleted'));
    }

    private function validated(Request $request): array
    {
        return $request->validate(['label' => 'required|string|max:60', 'recipient_name' => 'required|string|max:120', 'phone' => 'required|string|max:30', 'city' => 'required|string|max:100', 'district' => 'required|string|max:100', 'street' => 'required|string|max:180', 'building' => 'nullable|string|max:60', 'details' => 'nullable|string|max:500']);
    }
}
