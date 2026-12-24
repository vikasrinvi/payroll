<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class ProfileController extends Controller
{
    use RendersAjax;

    public function edit(Request $request)
    {
        return $this->renderPage($request, 'profile.edit', [
            'user' => $request->user(),
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160', new \App\Rules\FieldRule('person_name')],
            'email' => ['required', 'email', 'max:160', 'unique:users,email,' . $user->id],
            'phone' => ['nullable', 'string', 'max:40', new \App\Rules\FieldRule('phone')],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        if (! empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        if ($request->hasFile('avatar')) {
            $data['avatar_path'] = \App\Support\PublicUpload::image($request->file('avatar'), 'profiles', 'avatar-' . $user->id, 'avatar');
        }

        unset($data['avatar']);
        $user->update($data);

        if ($user->employee) {
            $user->employee->update([
                'name' => $user->name,
                'email' => $user->email,
            ]);
        }

        if ($request->ajax()) {
            return response()->json([
                'message' => __('messages.profile.updated'),
                'reload' => true,
            ]);
        }

        return redirect()->route('profile.edit')->with('status', __('messages.profile.updated'));
    }
}
