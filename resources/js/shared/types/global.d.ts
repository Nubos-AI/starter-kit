import type { ExtraColumnCatalogue } from '@/shared/extra-columns/types/extraColumns';
import type { TranslationCatalogue } from '@/shared/lib/i18n';
import type { Auth } from '@/shared/types/auth';
import type { MaintenanceState } from '@/shared/types/maintenance';
import type { UiExtension, UiOptions } from '@/shared/types/modules';
import type { AppNavigation } from '@/shared/types/navigation';
import type { PreferenceDocument } from '@/shared/types/preferences';
import type { TeamSummary } from '@/shared/types/teams';

declare module 'vite/client' {
  interface ImportMetaEnv {
    readonly VITE_APP_NAME: string;
    [key: string]: string | boolean | undefined;
  }

  interface ImportMeta {
    readonly env: ImportMetaEnv;
    readonly glob: {
      <T>(pattern: string): Record<string, () => Promise<T>>;
      <T>(pattern: string, options: { eager: true; import: 'default' }): Record<string, T>;
    };
  }
}

declare module '@inertiajs/core' {
  export interface InertiaConfig {
    sharedPageProps: {
      name: string;
      i18n: TranslationCatalogue;
      auth: Auth;
      navigation: AppNavigation;
      currentTeam: TeamSummary | null;
      availableTeams: TeamSummary[];
      uiModules: string[];
      uiExtensions: UiExtension[];
      uiOptions: UiOptions;
      registration?: { requiresCompanyName: boolean };
      contextKey: string;
      maintenance: MaintenanceState | null;
      reminderTypeOptions: Array<{ value: string; label: string }>;
      extraColumns?: ExtraColumnCatalogue;
      sidebarOpen: boolean;
      preferences: PreferenceDocument | null;
      vapidPublicKey: string;
    };
  }
}

declare module 'vue' {
  interface ComponentCustomProperties {
    $inertia: typeof Router;
    $page: Page;
    $headManager: ReturnType<typeof createHeadManager>;
  }
}
