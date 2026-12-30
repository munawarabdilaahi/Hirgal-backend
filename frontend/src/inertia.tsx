import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { AppProviders } from '@/app/providers/AppProviders';
import '@/pages/currentEmailLink';
import '@/styles/globals.css';

const pages = import.meta.glob<{ default: React.ComponentType }>(['./pages/*.tsx', '!./pages/*.test.tsx']);

void createInertiaApp({
  resolve: async (name) => {
    const workspaceEntry = name === 'Dashboard' || name === 'AccountSettings' ? 'Workspace' : name;
    const loadPage = pages[`./pages/${workspaceEntry}.tsx`];
    if (!loadPage) {
      throw new Error(`Unknown Inertia page: ${name}`);
    }
    return (await loadPage()).default;
  },
  setup({ el, App, props }) {
    createRoot(el).render(
      <AppProviders>
        <App {...props} />
      </AppProviders>,
    );
  },
});
