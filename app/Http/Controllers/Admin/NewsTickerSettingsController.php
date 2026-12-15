<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateNewsTickerSettingsRequest;
use App\Models\SiteSetting;
use App\Services\NewsTicker\NewsTickerSettingsService;
use Illuminate\Http\RedirectResponse;

class NewsTickerSettingsController extends Controller
{
    public function __invoke(UpdateNewsTickerSettingsRequest $request, NewsTickerSettingsService $service): RedirectResponse
    {
        $service->update(SiteSetting::current(), $request->validated());

        return redirect()->route('admin.news-tickers.index')->with('success', 'Apparence du bandeau enregistrée.');
    }
}
