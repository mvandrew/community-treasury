<?php

namespace App\Http\Controllers\Access;

use App\Actions\Access\SectionAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class CommunityController
{
    public function edit(): Response
    {
        $timezone = config('app.accounting_timezone');

        return Inertia::render('access/community', [
            'timezone' => $timezone,
            'accountingDate' => now($timezone)->format('d.m.Y'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            app(SectionAccess::class)->lockAdministrator($request->user());

            $data = $request->validate([
                'community_name' => ['required', 'string', 'max:255'],
                'timezone' => ['missing'],
            ], [
                'community_name.required' => 'Укажите название сообщества.',
                'community_name.max' => 'Название должно содержать не более 255 символов.',
            ]);

            DB::table('community_settings')->upsert(
                ['id' => 1, 'community_name' => $data['community_name']],
                ['id'],
                ['community_name'],
            );
        }, attempts: 3);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Название сообщества сохранено.']);

        return to_route('community.edit');
    }
}
