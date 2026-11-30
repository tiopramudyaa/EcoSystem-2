<?php

namespace App\Services\Legal;

use App\Models\Legal\VendorOnboarding\VendorRegistration;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VendorApplicationInput
{
    public static function profile(Request $request, bool $existing, bool $withFiles = false): array
    {
        $rules = [
            'company_name' => ['required', 'string', 'max:255'],
            'company_address' => ['nullable', 'string', 'max:2000'],
            'company_phone' => ['nullable', 'string', 'max:50'],
            'company_email' => ['nullable', 'email', 'max:255'],
            'company_website' => ['nullable', 'string', 'max:255'],
            'npwp' => ['nullable', 'string', 'max:50'],
            'nib' => ['nullable', 'string', 'max:50'],
            'business_type' => ['nullable', 'string', 'max:255'],
            'product_list' => ['nullable', 'string', 'max:3000'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_no' => ['nullable', 'string', 'max:50'],
            'bank_account_name' => ['nullable', 'string', 'max:255'],
            'pic_name' => ['nullable', 'string', 'max:255'],
            'pic_phone' => ['nullable', 'string', 'max:50'],
            'pic_email' => ['nullable', 'email', 'max:255'],
        ];
        if (!$existing) {
            $rules['vendor_type'] = ['required', Rule::in(array_keys(VendorRegistration::TYPE_LABELS))];
        }
        if ($withFiles) {
            $rules['files.*.*'] = self::fileRules();
        }
        $data = $request->validate($rules);
        unset($data['files']);
        return $data;
    }

    public static function fileRules(): array
    {
        $types = implode(',', VendorOnboardingService::DOCUMENT_EXTENSIONS);
        return ['nullable', 'file', 'mimes:' . $types, 'extensions:' . $types, 'max:' . VendorOnboardingService::DOCUMENT_MAX_KB];
    }
}
