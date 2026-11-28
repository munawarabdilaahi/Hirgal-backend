import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { router } from '@inertiajs/react';
import { ThemeProvider } from '@/app/providers/ThemeProvider';
import TwoFactorChallenge from './TwoFactorChallenge';

vi.mock('@inertiajs/react', () => ({
  router: {
    post: vi.fn(),
  },
}));

afterEach(() => {
  vi.clearAllMocks();
});

function renderTwoFactorChallengePage(props: { challenge_token: string; sessionMessage?: string | null }) {
  return render(
    <ThemeProvider>
      <TwoFactorChallenge {...props} />
    </ThemeProvider>,
  );
}

describe('TwoFactorChallenge Inertia page', () => {
  it('renders the 2FA challenge form with six digits', () => {
    renderTwoFactorChallengePage({ challenge_token: 'test-challenge-token' });

    expect(screen.getByRole('heading', { name: 'Verify your identity' })).toBeInTheDocument();
    expect(screen.getByLabelText(/Verification code, digit 1 of 6/)).toBeInTheDocument();
  });

  it('submits code via router.post and handles success', async () => {
    vi.mocked(router.post).mockImplementation((_url, _data, options) => {
      options?.onSuccess?.({} as never);
    });

    renderTwoFactorChallengePage({ challenge_token: 'test-challenge-token' });

    const digit1 = screen.getByLabelText(/Verification code, digit 1 of 6/);
    fireEvent.paste(digit1, {
      clipboardData: {
        getData: () => '123456',
      },
    });

    const submitBtn = screen.getByRole('button', { name: 'Verify' });
    fireEvent.click(submitBtn);

    await waitFor(() => {
      expect(router.post).toHaveBeenCalledWith(
        '/two-factor-challenge',
        {
          challenge_token: 'test-challenge-token',
          code: '123456',
        },
        expect.any(Object),
      );
    });
  });

  it('displays validation error message when server rejects code instead of generic error', async () => {
    vi.mocked(router.post).mockImplementation((_url, _data, options) => {
      options?.onError?.({
        code: 'The authentication code is invalid or has expired.',
      });
    });

    renderTwoFactorChallengePage({ challenge_token: 'test-challenge-token' });

    const digit1 = screen.getByLabelText(/Verification code, digit 1 of 6/);
    fireEvent.paste(digit1, {
      clipboardData: {
        getData: () => '123456',
      },
    });

    const submitBtn = screen.getByRole('button', { name: 'Verify' });
    fireEvent.click(submitBtn);

    expect(
      await screen.findAllByText('The authentication code is invalid or has expired.'),
    ).not.toHaveLength(0);
    expect(screen.queryByText('Something went wrong. Please try again.')).not.toBeInTheDocument();
  });

  it('submits recovery code via router.post and handles recovery validation errors', async () => {
    vi.mocked(router.post).mockImplementation((_url, _data, options) => {
      options?.onError?.({
        recovery_code: 'The authentication code is invalid or has expired.',
      });
    });

    renderTwoFactorChallengePage({ challenge_token: 'test-challenge-token' });

    fireEvent.click(screen.getByRole('button', { name: 'Use a recovery code' }));
    const recoveryInput = screen.getByLabelText(/Recovery code/);
    fireEvent.change(recoveryInput, { target: { value: 'ABCD-1234' } });

    const submitBtn = screen.getByRole('button', { name: 'Verify' });
    fireEvent.click(submitBtn);

    await waitFor(() => {
      expect(router.post).toHaveBeenCalledWith(
        '/two-factor-challenge',
        {
          challenge_token: 'test-challenge-token',
          recovery_code: 'ABCD-1234',
        },
        expect.any(Object),
      );
    });

    expect(
      await screen.findAllByText('The authentication code is invalid or has expired.'),
    ).not.toHaveLength(0);
  });

  it('cancels challenge via router.post', () => {
    renderTwoFactorChallengePage({ challenge_token: 'test-challenge-token' });

    fireEvent.click(screen.getByRole('button', { name: 'Back to sign in' }));

    expect(router.post).toHaveBeenCalledWith('/two-factor-challenge/cancel');
  });
});
