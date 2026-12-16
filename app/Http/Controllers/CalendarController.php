<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Spatie\IcalendarGenerator\Components\Calendar;
use Spatie\IcalendarGenerator\Components\Event;

class CalendarController extends Controller
{
    public function show(Product $product): ResponseFactory|Response
    {
        $calendar = Calendar::create($product->campaign->name)
            ->event(
                Event::create($product->campaign->name)
                    ->description(in_array($product->description, [null, '', '0'], true) ? '' : $product->description)
                    ->address(in_array($product->place, [null, '', '0'], true) ? '' : $product->place)
                    ->startsAt(Date::parse($product->start_date))
                    ->endsAt(Date::parse($product->end_date))
            );

        return response($calendar->get(), 200, [
            'Content-Type' => 'text/calendar',
            'Content-Disposition' => 'attachment; filename="'.Str::slug($product->name, '-').'.ics"',
            'charset' => 'utf-8',
        ]);
    }
}
