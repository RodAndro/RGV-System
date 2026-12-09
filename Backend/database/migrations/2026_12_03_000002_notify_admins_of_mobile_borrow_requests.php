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
CREATE OR REPLACE FUNCTION public.notify_admins_of_mobile_borrow_request()
RETURNS trigger
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = public, pg_temp
AS $$
DECLARE
    v_auth_user_id uuid;
    v_employee_id bigint;
    v_employee_name text;
BEGIN
    v_auth_user_id := COALESCE(
        NULLIF(current_setting('request.jwt.claim.sub', true), ''),
        NULLIF(current_setting('request.jwt.claims', true), '')::jsonb ->> 'sub'
    )::uuid;
    IF v_auth_user_id IS NULL THEN
        RETURN NEW;
    END IF;

    SELECT employee.id, employee.name
    INTO v_employee_id, v_employee_name
    FROM public.users AS employee
    WHERE employee.supabase_auth_id = v_auth_user_id
      AND employee.is_active = true
      AND employee.deleted_at IS NULL
      AND EXISTS (
          SELECT 1
          FROM public.model_has_roles AS assignment
          JOIN public.roles AS assigned_role ON assigned_role.id = assignment.role_id
          WHERE assignment.model_id = employee.id
            AND assignment.model_type = 'App\Models\User'
            AND assigned_role.name = 'employee'
            AND assigned_role.guard_name = 'web'
      )
    LIMIT 1;

    IF v_employee_id IS NULL OR NEW.employee_id <> v_employee_id THEN
        RETURN NEW;
    END IF;

    INSERT INTO public.notifications (
        user_id,
        type,
        title,
        message,
        link,
        is_read,
        created_at,
        updated_at
    )
    SELECT
        admin.id,
        'borrow_request',
        'New Borrow Request Received',
        'New borrow request from ' || v_employee_name || ' for ' ||
            to_char(NEW.borrow_date, 'Mon DD, YYYY'),
        '/admin/borrow-requests/' || NEW.id::text,
        false,
        now(),
        now()
    FROM public.users AS admin
    JOIN public.model_has_roles AS assignment ON assignment.model_id = admin.id
    JOIN public.roles AS assigned_role ON assigned_role.id = assignment.role_id
    WHERE assignment.model_type = 'App\Models\User'
      AND assigned_role.name = 'admin'
      AND assigned_role.guard_name = 'web'
      AND admin.is_active = true
      AND admin.deleted_at IS NULL
      AND NOT EXISTS (
          SELECT 1
          FROM public.notification_preferences AS preference
          WHERE preference.user_id = admin.id
            AND preference.type = 'borrow_request'
            AND preference.in_app_enabled = false
      );

    RETURN NEW;
END;
$$;

REVOKE ALL ON FUNCTION public.notify_admins_of_mobile_borrow_request() FROM PUBLIC;

DROP TRIGGER IF EXISTS notify_admins_of_mobile_borrow_request
    ON public.borrow_requests;

CREATE TRIGGER notify_admins_of_mobile_borrow_request
    AFTER INSERT ON public.borrow_requests
    FOR EACH ROW
    EXECUTE FUNCTION public.notify_admins_of_mobile_borrow_request();
SQL);
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS notify_admins_of_mobile_borrow_request
    ON public.borrow_requests;
DROP FUNCTION IF EXISTS public.notify_admins_of_mobile_borrow_request();
SQL);
    }
};
