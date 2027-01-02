<?php

namespace App\Modules\Identity;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EmployeePhone
{
    public static function normalize(?string $phone): ?string
    {
        $phone = trim(strtr($phone ?? '', ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']));
        $phone = preg_replace('/[\s().-]+/u', '', $phone) ?? '';
        if (str_starts_with($phone, '00')) {
            $phone = '+'.substr($phone, 2);
        }
        if ($phone === '') {
            return null;
        }
        if (! preg_match('/^\+[1-9][0-9]{6,14}$/D', $phone)) {
            throw ValidationException::withMessages(['phone' => 'أدخل رقم هاتف دوليًا صحيحًا مع رمز الدولة.']);
        }

        return $phone;
    }

    /** Must run in the transaction that saves the employee. Tenant lock serializes reservations. */
    public function assign(Membership $member, ?string $phone): void
    {
        Tenant::query()->lockForUpdate()->findOrFail($member->tenant_id);
        $phone = self::normalize($phone);
        $old = $member->phone;
        if ($old === $phone) {
            return;
        }
        if ($phone !== null) {
            $claim = DB::table('employee_phone_claims')->where('tenant_id', $member->tenant_id)->where('phone', $phone)->first();
            $exists = Membership::query()->where('tenant_id', $member->tenant_id)->where('role', 'employee')->where('phone', $phone)->where('id', '!=', $member->id)->exists();
            if ($exists || ($claim && $claim->membership_id !== $member->id)) {
                throw ValidationException::withMessages(['phone' => 'رقم الهاتف مستخدم لموظف آخر في هذه الشركة.']);
            }
            DB::table('employee_phone_claims')->updateOrInsert(['tenant_id' => $member->tenant_id, 'phone' => $phone], ['membership_id' => $member->id]);
        }
        $member->phone = $phone;
        $member->save();
        if ($old !== null && ! Membership::query()->where('tenant_id', $member->tenant_id)->where('role', 'employee')->where('phone', $old)->exists()) {
            DB::table('employee_phone_claims')->where('tenant_id', $member->tenant_id)->where('phone', $old)->delete();
        }
    }
}
