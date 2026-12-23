<?php

namespace App\Http\Controllers\Companies;

use App\Http\Controllers\Controller;
use App\Http\Resources\Companies\EditableCompanyResource;
use App\Media\ImageStore;
use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CompanyLogoController extends Controller
{
    public function store(Request $request, Company $company, ImageStore $images): EditableCompanyResource
    {
        Gate::authorize('update', $company);
        $request->validate(['logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('media.max_upload_kb')]]);

        $old = $company->logo_path;
        $company->logo_path = $images->store($request->file('logo'), "companies/{$company->id}/logo", 'logo');
        $company->save();
        $images->delete($old, 'logo');

        return new EditableCompanyResource($company->load('products.images'));
    }

    public function destroy(Company $company, ImageStore $images): EditableCompanyResource
    {
        Gate::authorize('update', $company);

        $images->delete($company->logo_path, 'logo');
        $company->logo_path = null;
        $company->save();

        return new EditableCompanyResource($company->load('products.images'));
    }
}
