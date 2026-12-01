<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
create or replace function public.mobile_update_employee_profile(
    p_name text,
    p_phone text
)
returns jsonb
language plpgsql
security definer
set search_path = public
as $$
declare
    v_employee_id bigint;
    v_phone text := nullif(trim(p_phone), '');
begin
    v_employee_id := public.mobile_assert_access();
    if p_name is null or length(trim(p_name)) = 0 or length(trim(p_name)) > 255 then
        raise exception 'Enter a valid name.' using errcode = '22023';
    end if;
    if v_phone is not null and v_phone !~ '^[0-9]{1,11}$' then
        raise exception 'The phone number may contain up to 11 digits only.' using errcode = '22023';
    end if;

    update public.users
    set name = trim(p_name), phone = v_phone, updated_at = now()
    where id = v_employee_id;

    update auth.users
    set raw_user_meta_data = coalesce(raw_user_meta_data, '{}'::jsonb)
            || jsonb_build_object('name', trim(p_name), 'phone', v_phone),
        updated_at = now()
    where id = auth.uid();

    return public.mobile_employee_profile();
end;
$$;

revoke all on function public.mobile_update_employee_profile(text, text) from public, anon;
grant execute on function public.mobile_update_employee_profile(text, text) to authenticated;
notify pgrst, 'reload schema';
SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
drop function if exists public.mobile_update_employee_profile(text, text);
notify pgrst, 'reload schema';
SQL);
    }
};
