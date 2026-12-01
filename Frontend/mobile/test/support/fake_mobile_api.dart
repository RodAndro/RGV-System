import 'package:rgv_employee_app/core/network/supabase_mobile_client.dart';
import 'package:supabase_flutter/supabase_flutter.dart';

class FakeMobileApi extends SupabaseMobileClient {
  FakeMobileApi()
    : super(
        supabase: SupabaseClient(
          'https://example.supabase.co',
          'test-publishable-key',
          authOptions: const AuthClientOptions(autoRefreshToken: false),
        ),
      );
}
