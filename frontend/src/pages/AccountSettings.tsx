import { AccountSettings } from '@/features/account/AccountSettings';
import { authApi } from '@/services/api/authApi';
import type { ApiUser, UpdateProfileRequest } from '@/services/api/contracts';

export default function AccountSettingsPage({ user, onUserChanged }: {
  user: ApiUser;
  onUserChanged: (user: ApiUser) => void;
}) {
  async function save(payload: UpdateProfileRequest): Promise<void> {
    onUserChanged(await authApi.updateProfile(payload));
  }

  return (
    <AccountSettings
      onSignedOut={() => window.location.assign('/login')}
      onUserChanged={onUserChanged}
      save={save}
      user={user}
      workspacePlans
    />
  );
}
