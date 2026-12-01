import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';
import 'package:rgv_employee_app/core/network/supabase_mobile_client.dart';
import 'package:rgv_employee_app/core/theme/app_theme.dart';
import 'package:rgv_employee_app/features/account/screens/account_settings_screen.dart';
import 'package:rgv_employee_app/features/auth/data/auth_repository.dart';
import 'package:rgv_employee_app/features/auth/models/user.dart' as mobile;
import 'package:rgv_employee_app/features/auth/providers/auth_provider.dart';
import 'package:supabase_flutter/supabase_flutter.dart';

void main() {
  testWidgets(
    'account settings splits the profile and saves name and phone to Supabase',
    (tester) async {
      final api = _ProfileApi();
      final auth = AuthProvider(repository: _AuthenticatedRepository(api));
      await auth.restoreSession();

      await tester.pumpWidget(
        ChangeNotifierProvider.value(
          value: auth,
          child: MaterialApp(
            theme: buildAppTheme(),
            home: const AccountSettingsScreen(),
          ),
        ),
      );

      expect(_field(tester, 'account-first-name').controller!.text, 'Maria');
      expect(_field(tester, 'account-middle-initial').controller!.text, 'B');
      expect(_field(tester, 'account-surname').controller!.text, 'Dela Cruz');
      expect(_field(tester, 'account-phone').controller!.text, '09123456789');
      expect(find.text('0912 345 6789'), findsOneWidget);

      await tester.enterText(
        find.byKey(const ValueKey('account-first-name')),
        'Ana',
      );
      await tester.enterText(
        find.byKey(const ValueKey('account-middle-initial')),
        'm',
      );
      await tester.enterText(
        find.byKey(const ValueKey('account-surname')),
        'Reyes',
      );
      await tester.enterText(
        find.byKey(const ValueKey('account-phone')),
        '091234567890',
      );
      expect(_field(tester, 'account-phone').controller!.text, '09123456789');

      await tester.ensureVisible(find.text('Save Changes'));
      await tester.tap(find.text('Save Changes'));
      await tester.pumpAndSettle();

      expect(api.patchPath, 'profile');
      expect(api.patchBody, {'name': 'Ana M. Reyes', 'phone': '09123456789'});
      expect(auth.user?.name, 'Ana M. Reyes');
      expect(auth.user?.phone, '09123456789');
    },
  );

  testWidgets('middle initial and phone may be left blank', (tester) async {
    final api = _ProfileApi();
    final auth = AuthProvider(repository: _AuthenticatedRepository(api));
    await auth.restoreSession();

    await tester.pumpWidget(
      ChangeNotifierProvider.value(
        value: auth,
        child: MaterialApp(
          theme: buildAppTheme(),
          home: const AccountSettingsScreen(),
        ),
      ),
    );
    await tester.enterText(
      find.byKey(const ValueKey('account-middle-initial')),
      '',
    );
    await tester.enterText(find.byKey(const ValueKey('account-phone')), '');

    await tester.ensureVisible(find.text('Save Changes'));
    await tester.tap(find.text('Save Changes'));
    await tester.pumpAndSettle();

    expect(api.patchBody, {'name': 'Maria Dela Cruz', 'phone': null});
  });
}

TextFormField _field(WidgetTester tester, String key) =>
    tester.widget<TextFormField>(find.byKey(ValueKey(key)));

class _AuthenticatedRepository extends AuthRepository {
  _AuthenticatedRepository(this.api)
    : super(
        SupabaseClient(
          'https://example.supabase.co',
          'test-publishable-key',
          authOptions: const AuthClientOptions(autoRefreshToken: false),
        ),
        api,
      );

  final _ProfileApi api;

  @override
  Future<bool> get hasSession async => true;

  @override
  Future<LoginSuccess> restore() async => const LoginSuccess(
    user: mobile.User(
      id: 21,
      name: 'Maria B. Dela Cruz',
      email: 'maria@example.com',
      phone: '09123456789',
    ),
  );
}

class _ProfileApi extends SupabaseMobileClient {
  _ProfileApi()
    : super(
        supabase: SupabaseClient(
          'https://example.supabase.co',
          'test-publishable-key',
          authOptions: const AuthClientOptions(autoRefreshToken: false),
        ),
      );

  String? patchPath;
  Map<String, dynamic>? patchBody;

  @override
  Future<Map<String, dynamic>> patch(
    String path, {
    Map<String, dynamic>? body,
  }) async {
    patchPath = path;
    patchBody = body;
    return {
      'user': {
        'id': 21,
        'name': body?['name'],
        'email': 'maria@example.com',
        'phone': body?['phone'],
        'is_active': true,
        'mfa_enabled': false,
        'role': 'employee',
      },
    };
  }
}
