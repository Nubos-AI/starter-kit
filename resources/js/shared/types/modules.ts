import type { Component } from 'vue';
import type { SelectOption } from '@/shared/types/ui';

export type ModuleComponentLoader = () => Promise<{ default: Component }>;

export interface UiExtensionScope {
  objectTypes?: string[];
  roles?: string[];
}

export interface UiExtension {
  id: string;
  module: string;
  point: string;
  component: string;
  order: number;
  label: string;
  scope?: UiExtensionScope;
  props?: Record<string, unknown>;
}

export type UiOptions = Record<string, SelectOption[]>;

export interface UiExtensionState {
  modules: string[];
  extensions: UiExtension[];
  options: UiOptions;
  page: Record<string, unknown>;
}
