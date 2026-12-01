<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
create or replace function public.link_mobile_employee()
returns trigger
language plpgsql
security definer
set search_path = public
as $function$
begin
    if tg_op = 'DELETE' then
        update public.users set supabase_auth_id = null where supabase_auth_id = old.id;
        return old;
    end if;

    if tg_op = 'UPDATE'
       and new.email is not distinct from old.email
       and new.email_confirmed_at is not distinct from old.email_confirmed_at
       and new.encrypted_password is not distinct from old.encrypted_password then
        return new;
    end if;

    update public.users set supabase_auth_id = null
    where supabase_auth_id = new.id and lower(email) <> lower(coalesce(new.email, ''));

    if new.email_confirmed_at is not null and new.email is not null then
        update public.users as employee
        set supabase_auth_id = new.id,
            password = coalesce(
                nullif(
                    case
                        when left(new.encrypted_password, 4) = '$2a$' then '$2y$' || substr(new.encrypted_password, 5)
                        else new.encrypted_password
                    end,
                    ''
                ),
                employee.password
            )
        where lower(employee.email) = lower(new.email)
          and employee.is_active = true
          and (employee.supabase_auth_id is null or employee.supabase_auth_id = new.id)
          and exists (
              select 1 from public.model_has_roles as assignment
              join public.roles as role on role.id = assignment.role_id
              where assignment.model_id = employee.id
                and assignment.model_type = 'App\Models\User'
                and role.name = 'employee' and role.guard_name = 'web'
          );
    end if;

    return new;
end;
$function$;
SQL);

        DB::statement(<<<'SQL'
update public.users
set password = '$2y$' || substr(password, 5)
where left(password, 4) = '$2a$'
SQL);
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
create or replace function public.link_mobile_employee()
returns trigger
language plpgsql
security definer
set search_path = public
as $function$
begin
    if tg_op = 'DELETE' then
        update public.users set supabase_auth_id = null where supabase_auth_id = old.id;
        return old;
    end if;

    if tg_op = 'UPDATE'
       and new.email is not distinct from old.email
       and new.email_confirmed_at is not distinct from old.email_confirmed_at
       and new.encrypted_password is not distinct from old.encrypted_password then
        return new;
    end if;

    update public.users set supabase_auth_id = null
    where supabase_auth_id = new.id and lower(email) <> lower(coalesce(new.email, ''));

    if new.email_confirmed_at is not null and new.email is not null then
        update public.users as employee
        set supabase_auth_id = new.id,
            password = coalesce(nullif(new.encrypted_password, ''), employee.password)
        where lower(employee.email) = lower(new.email)
          and employee.is_active = true
          and (employee.supabase_auth_id is null or employee.supabase_auth_id = new.id)
          and exists (
              select 1 from public.model_has_roles as assignment
              join public.roles as role on role.id = assignment.role_id
              where assignment.model_id = employee.id
                and assignment.model_type = 'App\Models\User'
                and role.name = 'employee' and role.guard_name = 'web'
          );
    end if;

    return new;
end;
$function$;
SQL);
    }
};
