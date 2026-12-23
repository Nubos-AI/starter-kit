import { usePage } from '@inertiajs/vue3';
import { computed, inject, provide, toValue } from 'vue';
import type { ComputedRef, InjectionKey, MaybeRefOrGetter } from 'vue';
import type { UiExtension, UiExtensionState } from '@/shared/types/modules';

const extensionStateKey: InjectionKey<ComputedRef<UiExtensionState>> = Symbol('ui-extensions');

export function provideUiExtensions(state: ComputedRef<UiExtensionState>): void {
  provide(extensionStateKey, state);
}

export function provideSharedUiExtensions(): void {
  const page = usePage();

  provideUiExtensions(
    computed(() => ({
      modules: page.props.uiModules ?? [],
      extensions: page.props.uiExtensions ?? [],
      options: page.props.uiOptions ?? {},
      page: page.props,
    })),
  );
}

export function useUiExtensions(): ComputedRef<UiExtensionState> {
  return inject(
    extensionStateKey,
    computed(() => ({
      modules: [],
      extensions: [],
      options: {},
      page: {},
    })),
  );
}

export function extensionsAt(state: UiExtensionState, point: string): UiExtension[] {
  return state.extensions.filter((extension) => extension.point === point);
}

export function useRowActionsPoint(point: MaybeRefOrGetter<string | undefined>): ComputedRef<string | undefined> {
  const state = useUiExtensions();

  return computed(() => {
    const name = toValue(point);

    return name !== undefined && extensionsAt(state.value, name).length > 0 ? name : undefined;
  });
}
