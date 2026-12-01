import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';

import '../../../core/errors/app_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../auth/providers/auth_provider.dart';
import 'change_password_screen.dart';

class AccountSettingsScreen extends StatefulWidget {
  const AccountSettingsScreen({super.key});

  @override
  State<AccountSettingsScreen> createState() => _AccountSettingsScreenState();
}

class _AccountSettingsScreenState extends State<AccountSettingsScreen> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _firstNameController;
  late final TextEditingController _middleInitialController;
  late final TextEditingController _surnameController;
  late final TextEditingController _phoneController;
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    final user = context.read<AuthProvider>().user;
    final name = _parseName(user?.name ?? '');
    _firstNameController = TextEditingController(text: name.firstName);
    _middleInitialController = TextEditingController(text: name.middleInitial);
    _surnameController = TextEditingController(text: name.surname);
    _phoneController = TextEditingController(text: user?.phone ?? '');
  }

  @override
  void dispose() {
    _firstNameController.dispose();
    _middleInitialController.dispose();
    _surnameController.dispose();
    _phoneController.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (!_formKey.currentState!.validate()) return;

    final middleInitial = _middleInitialController.text.trim().toUpperCase();
    final name = [
      _firstNameController.text.trim(),
      if (middleInitial.isNotEmpty) '$middleInitial.',
      _surnameController.text.trim(),
    ].join(' ');
    final phone = _phoneController.text.trim();

    setState(() {
      _saving = true;
      _error = null;
    });

    try {
      await context.read<AuthProvider>().updateProfile(
        name: name,
        phone: phone.isEmpty ? null : phone,
      );
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: const Text('Profile updated.'),
            backgroundColor: RgvColors.success,
          ),
        );
      }
    } on AppException catch (e) {
      setState(() => _error = e.userMessage);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final user = context.watch<AuthProvider>().user;
    return Scaffold(
      appBar: AppBar(title: const Text('Account Settings')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Form(
            key: _formKey,
            child: Card(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      'Profile',
                      style: TextStyle(
                        fontSize: 16,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    const SizedBox(height: 16),
                    if (_error != null) ...[
                      Container(
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: RgvColors.dangerBackground,
                          borderRadius: BorderRadius.circular(12),
                        ),
                        child: Text(
                          _error!,
                          style: const TextStyle(color: RgvColors.dangerText),
                        ),
                      ),
                      const SizedBox(height: 16),
                    ],
                    TextFormField(
                      key: const ValueKey('account-first-name'),
                      controller: _firstNameController,
                      maxLength: 100,
                      decoration: const InputDecoration(
                        labelText: 'First Name',
                        prefixIcon: Icon(Icons.person_outline),
                      ),
                      textCapitalization: TextCapitalization.words,
                      textInputAction: TextInputAction.next,
                      validator: (value) =>
                          value == null || value.trim().isEmpty
                          ? 'Enter your first name.'
                          : null,
                    ),
                    const SizedBox(height: 8),
                    TextFormField(
                      key: const ValueKey('account-middle-initial'),
                      controller: _middleInitialController,
                      maxLength: 1,
                      decoration: const InputDecoration(
                        labelText: 'Middle Initial (MI)',
                      ),
                      textCapitalization: TextCapitalization.characters,
                      textInputAction: TextInputAction.next,
                      validator: (value) {
                        final middleInitial = value?.trim() ?? '';
                        if (middleInitial.isNotEmpty &&
                            !RegExp(
                              r'^\p{L}$',
                              unicode: true,
                            ).hasMatch(middleInitial)) {
                          return 'Enter one letter or leave this blank.';
                        }
                        return null;
                      },
                    ),
                    const SizedBox(height: 8),
                    TextFormField(
                      key: const ValueKey('account-surname'),
                      controller: _surnameController,
                      maxLength: 100,
                      decoration: const InputDecoration(labelText: 'Surname'),
                      textCapitalization: TextCapitalization.words,
                      textInputAction: TextInputAction.next,
                      validator: (value) =>
                          value == null || value.trim().isEmpty
                          ? 'Enter your surname.'
                          : null,
                    ),
                    const SizedBox(height: 8),
                    TextFormField(
                      key: const ValueKey('account-phone'),
                      controller: _phoneController,
                      keyboardType: TextInputType.phone,
                      inputFormatters: [
                        FilteringTextInputFormatter.digitsOnly,
                        LengthLimitingTextInputFormatter(11),
                      ],
                      decoration: const InputDecoration(
                        labelText: 'Phone Number',
                        hintText: '0912 345 6789',
                        helperText:
                            'Enter up to 11 digits without spaces (example: 0912 345 6789).',
                        prefixIcon: Icon(Icons.phone_outlined),
                      ),
                      textInputAction: TextInputAction.next,
                      validator: (value) {
                        final phone = value?.trim() ?? '';
                        if (phone.isNotEmpty &&
                            !RegExp(r'^[0-9]{1,11}$').hasMatch(phone)) {
                          return 'Enter up to 11 digits only.';
                        }
                        return null;
                      },
                    ),
                    const SizedBox(height: 16),
                    TextFormField(
                      key: const ValueKey('account-email'),
                      enabled: false,
                      initialValue: user?.email ?? '',
                      decoration: const InputDecoration(
                        labelText: 'Email (read-only)',
                        prefixIcon: Icon(Icons.email_outlined),
                      ),
                    ),
                    const SizedBox(height: 16),
                    Align(
                      alignment: Alignment.centerRight,
                      child: ElevatedButton(
                        onPressed: _saving ? null : _save,
                        child: _saving
                            ? const SizedBox(
                                height: 20,
                                width: 20,
                                child: CircularProgressIndicator(
                                  strokeWidth: 2.5,
                                  color: Colors.white,
                                ),
                              )
                            : const Text('Save Changes'),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
          const SizedBox(height: 16),
          Card(
            child: Column(
              children: [
                ListTile(
                  leading: const Icon(
                    Icons.lock_outline,
                    color: RgvColors.primary,
                  ),
                  title: const Text('Change password'),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () => Navigator.push(
                    context,
                    MaterialPageRoute(
                      builder: (_) => const ChangePasswordScreen(),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  ({String firstName, String middleInitial, String surname}) _parseName(
    String fullName,
  ) {
    final parts = fullName.trim().split(RegExp(r'\s+'));
    if (parts.length == 1 && parts.first.isEmpty) {
      return (firstName: '', middleInitial: '', surname: '');
    }

    final middleIndex = parts.indexWhere(
      (part) => RegExp(r'^\p{L}\.$', unicode: true).hasMatch(part),
    );
    if (middleIndex > 0 && middleIndex < parts.length - 1) {
      return (
        firstName: parts.take(middleIndex).join(' '),
        middleInitial: parts[middleIndex][0],
        surname: parts.skip(middleIndex + 1).join(' '),
      );
    }

    return (
      firstName: parts.first,
      middleInitial: '',
      surname: parts.skip(1).join(' '),
    );
  }
}
