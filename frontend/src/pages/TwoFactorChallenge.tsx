import { router } from '@inertiajs/react';
import { MemoryRouter } from 'react-router-dom';
import { TwoFactorChallengeForm } from '@/features/auth/pages/TwoFactorChallengeRoute';
import { ApiError } from '@/services/api/ApiError';

interface TwoFactorChallengeProps {
  challenge_token: string;
  sessionMessage?: string | null;
}

export default function TwoFactorChallenge({
  challenge_token,
  sessionMessage,
}: TwoFactorChallengeProps) {
  return (
    <MemoryRouter initialEntries={['/two-factor-challenge']}>
      <TwoFactorChallengeForm
        challengeToken={challenge_token}
        loginUrl="/login"
        onCancel={() => {
          router.post('/two-factor-challenge/cancel');
        }}
        sessionMessage={sessionMessage}
        verify={(data) =>
          new Promise((resolve, reject) => {
            router.post(
              '/two-factor-challenge',
              {
                challenge_token,
                ...(data.code ? { code: data.code } : {}),
                ...(data.recovery_code ? { recovery_code: data.recovery_code } : {}),
              },
              {
                onSuccess: () => resolve(),
                onError: (errors) => {
                  const errorMessages: Record<string, string[]> = Object.fromEntries(
                    Object.entries(errors).map(([key, val]) => [
                      key,
                      Array.isArray(val) ? val.map(String) : [String(val)],
                    ])
                  );
                  const primaryMessage =
                    Object.values(errorMessages)[0]?.[0] || 'The authentication code is invalid or has expired.';
                  reject(new ApiError(primaryMessage, 422, 'VALIDATION_ERROR', errorMessages));
                },
                onCancel: () => reject(new ApiError('Verification cancelled.', 400)),
                onHttpException: () => {
                  reject(
                    new ApiError(
                      'Verification request failed. Please check your connection and try again.',
                      500
                    )
                  );
                  return false;
                },
                onNetworkError: (error) => {
                  reject(
                    new ApiError(
                      error.message || 'We could not reach Hirgal. Check your connection and try again.',
                      null
                    )
                  );
                  return false;
                },
              },
            );
          })
        }
      />
    </MemoryRouter>
  );
}
