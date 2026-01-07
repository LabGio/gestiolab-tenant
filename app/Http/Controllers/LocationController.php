<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LocationController extends Controller
{
    public function provinces($countryCode)
    {
        $country = DB::table('countries')->where('code', $countryCode)->first();
        if (! $country) {
            return response()->json([], 404);
        }

        $provinces = DB::table('administrative_areas')
            ->where('country_id', $country->id)
            ->orderBy('name')
            ->get();

        return response()->json($provinces);
    }

    public function cities($provinceCode)
    {
        $province = DB::table('administrative_areas')->where('code', $provinceCode)->first();
        if (! $province) {
            return response()->json([], 404);
        }

        $cities = DB::table('cities')->where('area_id', $province->id)->orderBy('name')->get();
        return response()->json($cities);
    }

    public function postalCodes($cityId)
    {
        $codes = DB::table('postal_codes')->where('city_id', $cityId)->orderBy('is_primary', 'desc')->get();
        return response()->json($codes);
    }
}
