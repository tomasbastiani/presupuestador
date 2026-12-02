<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CompanyController extends Controller
{
    public function show(Request $request)
    {
        return $request->user()->company;
    }

    public function update(CompanyRequest $request)
    {
        $company = $request->user()->company;
        $data = $request->safe()->except('logo');

        if ($request->hasFile('logo')) {
            if ($company->logo_path) {
                Storage::disk('local')->delete($company->logo_path);
            }
            $data['logo_path'] = $request->file('logo')->store('branding/'.$company->id, 'local');
        }
        if ($request->boolean('remove_logo') && $company->logo_path) {
            Storage::disk('local')->delete($company->logo_path);
            $data['logo_path'] = null;
        }
        unset($data['remove_logo']);

        $company->update($data);

        return $company->fresh();
    }

    public function logo(Request $request)
    {
        $company = $request->user()->company;
        abort_unless($company->logo_path && Storage::disk('local')->exists($company->logo_path), 404);

        return response()->file(Storage::disk('local')->path($company->logo_path));
    }
}
