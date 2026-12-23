import { existsSync, readFileSync, readdirSync, realpathSync } from 'node:fs';
import { join, sep } from 'node:path';
import type { Alias, Plugin } from 'vite';

interface ModuleSource {
  module: string;
  paths: string[];
  original: string;
  movedFiles: Record<string, string>;
}

interface ModuleFile {
  source: ModuleSource;
  path: string;
}

export interface ModuleOverrideResolver {
  resolve<Resolved extends { id: string }>(
    source: string,
    importer: string | undefined,
    resolveDefault: (source: string, importer: string | undefined) => Promise<Resolved | null>,
  ): Promise<Resolved | null>;
  overrideRoot: string;
}

function directories(path: string): string[] {
  return existsSync(path)
    ? readdirSync(path, { withFileTypes: true })
        .filter((entry) => entry.isDirectory() || entry.isSymbolicLink())
        .map((entry) => entry.name)
    : [];
}

function normalize(path: string): string {
  return path.split(sep).join('/');
}

function movedFilesOf(manifest: string): Record<string, string> {
  if (!existsSync(manifest)) {
    return {};
  }

  const parsed: unknown = JSON.parse(readFileSync(manifest, 'utf8'));
  const declared = typeof parsed === 'object' && parsed !== null && 'movedFiles' in parsed ? parsed.movedFiles : null;

  if (typeof declared !== 'object' || declared === null) {
    return {};
  }

  return Object.fromEntries(
    Object.entries(declared).filter((entry): entry is [string, string] => typeof entry[1] === 'string'),
  );
}

function moduleFileOf(path: string, sources: ModuleSource[]): ModuleFile | null {
  for (const source of sources) {
    const base = source.paths.find((candidate) => path.startsWith(`${candidate}/`));

    if (base !== undefined) {
      return { source, path: path.slice(base.length + 1) };
    }
  }

  return null;
}

export function installedModules(root: string): string[] {
  const vendor = join(root, 'vendor');

  return directories(vendor)
    .flatMap((owner) => directories(join(vendor, owner)).map((name) => `${owner}/${name}`))
    .filter((module) => existsSync(join(vendor, module, 'module.json')));
}

export function moduleAliases(root: string): Alias[] {
  const vendor = join(root, 'vendor');

  return [
    { find: /^@modules\/([^/]+\/[^/]+)\/public$/, replacement: `${vendor}/$1/resources/js/public.ts` },
    { find: /^@modules\/([^/]+\/[^/]+)$/, replacement: `${vendor}/$1/resources/js/index.ts` },
  ];
}

export function moduleOverrideRoot(root: string): string {
  return normalize(join(root, 'resources', 'js', 'vendor'));
}

export function ignoresVendorPath(root: string, modules: string[]): (path: string) => boolean {
  const vendor = normalize(join(root, 'vendor'));
  const overrides = moduleOverrideRoot(root);

  return (path) => {
    const normalized = normalize(path);

    if (normalized === overrides || normalized.startsWith(`${overrides}/`)) {
      return false;
    }

    if (!normalized.startsWith(`${vendor}/`)) {
      return normalized.includes('/vendor/');
    }

    const [owner, name] = normalized.slice(vendor.length + 1).split('/');

    return name === undefined
      ? !modules.some((module) => module.startsWith(`${owner}/`))
      : !modules.includes(`${owner}/${name}`);
  };
}

export function moduleOverrideResolver(root: string, modules: string[]): ModuleOverrideResolver {
  const overrideRoot = moduleOverrideRoot(root);
  const moduleSources: ModuleSource[] = modules.map((module) => {
    const source = normalize(join(root, 'vendor', module, 'resources', 'js'));
    const original = existsSync(source) ? normalize(realpathSync(source)) : source;

    return {
      module,
      paths: [...new Set([source, original])],
      original,
      movedFiles: movedFilesOf(join(root, 'vendor', module, 'module.json')),
    };
  });

  const overrideSources: ModuleSource[] = moduleSources.map((source) => ({
    ...source,
    paths: [`${overrideRoot}/${source.module}`],
  }));

  const originalOf = (importer: string): string | null => {
    const file = moduleFileOf(importer, overrideSources);

    if (file === null) {
      return null;
    }

    const current = Object.entries(file.source.movedFiles).find(([, former]) => former === file.path)?.[0];

    return `${file.source.original}/${current ?? file.path}`;
  };

  const overrideOf = (id: string): string | null => {
    const [path, ...query] = id.split('?');
    const file = moduleFileOf(normalize(path), moduleSources);

    if (file === null) {
      return null;
    }

    const former = file.source.movedFiles[file.path];
    const override = [file.path, ...(former === undefined ? [] : [former])]
      .map((path) => `${overrideRoot}/${file.source.module}/${path}`)
      .find((candidate) => existsSync(candidate));

    if (override === undefined) {
      return null;
    }

    return query.length === 0 ? override : `${override}?${query.join('?')}`;
  };

  return {
    overrideRoot,
    async resolve(source, importer, resolveDefault) {
      const original =
        importer !== undefined && source.startsWith('.') && !source.includes('?vue')
          ? originalOf(normalize(importer.split('?')[0]))
          : null;
      const effectiveImporter = original ?? importer;
      const resolved = await resolveDefault(source, effectiveImporter);

      if (resolved === null) {
        return null;
      }

      const override = overrideOf(resolved.id);

      return override === null ? resolved : { ...resolved, id: override };
    },
  };
}

export function moduleOverrides(root: string): Plugin {
  const overrides = moduleOverrideResolver(root, installedModules(root));

  return {
    name: 'nubos-module-overrides',
    enforce: 'pre',
    resolveId(source, importer, options) {
      if (source.startsWith('\0')) {
        return null;
      }

      return overrides.resolve(source, importer, (target, from) =>
        this.resolve(target, from, { ...options, skipSelf: true }),
      );
    },
    configureServer(server) {
      const reloadOnChange = (path: string): void => {
        if (!normalize(path).startsWith(`${overrides.overrideRoot}/`)) {
          return;
        }

        server.moduleGraph.invalidateAll();
        server.ws.send({ type: 'full-reload' });
      };

      server.watcher.on('add', reloadOnChange);
      server.watcher.on('unlink', reloadOnChange);
    },
  };
}
