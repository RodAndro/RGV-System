import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { AuthProvider } from '../auth/AuthProvider';
import { AppLayout } from '../components/AppLayout';

function renderShell(roles: string[]) {
  const user = {
    id: roles.includes('admin') ? 1 : 2,
    name: roles.includes('admin') ? 'Demo Admin' : 'Demo Employee',
    email: roles.includes('admin') ? 'admin@example.test' : 'employee@example.test',
    phone: null,
    is_active: true,
    mfa_enabled: false,
    roles,
  };

  vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
    const url = String(input);
    if (url.includes('/auth/me')) {
      return new Response(JSON.stringify({ data: user }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      });
    }
    return new Response(JSON.stringify({ data: [], meta: { page: 1, limit: 10, total: 0, total_pages: 0 } }), {
      status: 200,
      headers: { 'Content-Type': 'application/json' },
    });
  });

  window.localStorage.setItem('rgv.token', 'test-token');

  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });

  return render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter initialEntries={['/dashboard']}>
        <AuthProvider>
          <Routes>
            <Route element={<AppLayout />}>
              <Route path="/dashboard" element={<div>Page content</div>} />
            </Route>
          </Routes>
        </AuthProvider>
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

describe('AppLayout navbar toggle', () => {
  beforeEach(() => {
    window.localStorage.clear();
  });

  it.each([['admin'], ['employee']])(
    'hides and restores the navbar for %s role accounts',
    async (role) => {
      const user = userEvent.setup();
      renderShell([role]);

      const hideButton = await screen.findByRole('button', { name: /hide navbar/i });
      expect(screen.getByRole('navigation', { name: /main navigation/i })).toBeInTheDocument();
      expect(screen.getByRole('main')).toHaveClass('max-w-6xl');

      await user.click(hideButton);

      expect(screen.queryByRole('navigation', { name: /main navigation/i })).not.toBeInTheDocument();
      expect(screen.getByRole('main')).toHaveClass('max-w-full');
      expect(screen.getByText('Page content')).toBeInTheDocument();
      expect(window.localStorage.getItem('rgv.navbarHidden')).toBe('true');

      const showButton = screen.getByRole('button', { name: /show navbar/i });
      await user.click(showButton);

      expect(screen.getByRole('navigation', { name: /main navigation/i })).toBeInTheDocument();
      expect(screen.getByRole('main')).toHaveClass('max-w-6xl');
      expect(window.localStorage.getItem('rgv.navbarHidden')).toBe('false');
    },
  );
});
