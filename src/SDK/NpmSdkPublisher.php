<?php

declare(strict_types=1);

namespace Veloom\SDK;

/**
 * Generates the npm package scaffold for publishing the Veloom TypeScript SDK.
 *
 * Produces:
 *   - package.json  (name, version, exports, types, peerDependencies)
 *   - tsconfig.json (strict, bundler moduleResolution)
 *   - .github/workflows/publish-sdk.yml  (CI: publish on tag push)
 *
 * The generated files are returned as strings so the SdkEcosystemController
 * can serve them via the REST API or write them to disk via WP-CLI.
 */
final class NpmSdkPublisher
{
    /**
     * Generate the npm package.json for the TypeScript SDK.
     *
     * @param array<string, mixed> $openApiDocument
     */
    public function generatePackageJson(array $openApiDocument): string
    {
        $version = (string) ($openApiDocument['info']['version'] ?? '0.10.0');
        $siteUrl = function_exists('home_url') ? rtrim((string) home_url('/'), '/') : 'https://example.com';

        $package = [
            'name'        => '@veloom/sdk',
            'version'     => $version,
            'description' => 'Auto-generated TypeScript SDK for the Veloom headless WordPress API.',
            'keywords'    => ['veloom', 'wordpress', 'headless', 'sdk', 'typescript'],
            'homepage'    => 'https://veloom.dev',
            'repository'  => ['type' => 'git', 'url' => 'https://github.com/veloom/veloom'],
            'license'     => 'MIT',
            'type'        => 'module',
            'main'        => './dist/index.cjs',
            'module'      => './dist/index.js',
            'types'       => './dist/index.d.ts',
            'exports'     => [
                '.' => [
                    'import'  => ['types' => './dist/index.d.ts', 'default' => './dist/index.js'],
                    'require' => ['types' => './dist/index.d.cts', 'default' => './dist/index.cjs'],
                ],
            ],
            'files'       => ['dist', 'README.md'],
            'scripts'     => [
                'build'    => 'tsup src/index.ts --format esm,cjs --dts',
                'typecheck' => 'tsc --noEmit',
            ],
            'peerDependencies' => [
                'typescript' => '>=5.0.0',
            ],
            'peerDependenciesMeta' => [
                'typescript' => ['optional' => true],
            ],
            'devDependencies' => [
                'tsup'       => '^8.0.0',
                'typescript' => '^5.4.0',
            ],
            '_veloomApiUrl'     => $siteUrl . '/wp-json/veloom/v1',
            '_veloomApiVersion' => $version,
        ];

        return (string) json_encode($package, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    }

    /**
     * Generate a tsconfig.json for the SDK package.
     */
    public function generateTsConfig(): string
    {
        $config = [
            'compilerOptions' => [
                'target'            => 'ES2020',
                'module'            => 'ESNext',
                'moduleResolution'  => 'bundler',
                'lib'               => ['ES2020', 'DOM'],
                'strict'            => true,
                'declaration'       => true,
                'declarationMap'    => true,
                'sourceMap'         => true,
                'outDir'            => './dist',
                'rootDir'           => './src',
                'esModuleInterop'   => true,
                'forceConsistentCasingInFileNames' => true,
                'skipLibCheck'      => true,
            ],
            'include' => ['src'],
            'exclude' => ['node_modules', 'dist'],
        ];

        return (string) json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    }

    /**
     * Generate a GitHub Actions workflow for publishing the SDK to npm on version tags.
     */
    public function generatePublishWorkflow(): string
    {
        return <<<'YAML'
name: Publish @veloom/sdk to npm

on:
  push:
    tags:
      - 'sdk-v*'

jobs:
  publish:
    name: Build and publish SDK
    runs-on: ubuntu-latest
    permissions:
      contents: read
      id-token: write   # Required for npm provenance

    steps:
      - name: Checkout
        uses: actions/checkout@v4

      - name: Set up Node.js
        uses: actions/setup-node@v4
        with:
          node-version: '20'
          registry-url: 'https://registry.npmjs.org'

      - name: Install dependencies
        run: npm ci

      - name: Typecheck
        run: npm run typecheck

      - name: Build
        run: npm run build

      - name: Publish to npm
        run: npm publish --provenance --access public
        env:
          NODE_AUTH_TOKEN: ${{ secrets.NPM_TOKEN }}
YAML;
    }

    /**
     * Generate a minimal README for the npm package.
     *
     * @param array<string, mixed> $openApiDocument
     */
    public function generatePackageReadme(array $openApiDocument): string
    {
        $version = (string) ($openApiDocument['info']['version'] ?? '0.10.0');
        $siteUrl = function_exists('home_url') ? rtrim((string) home_url('/'), '/') : 'https://cms.example.com';

        return <<<MARKDOWN
# @veloom/sdk

Auto-generated TypeScript SDK for the [Veloom](https://veloom.dev) headless WordPress API.

**API version:** `{$version}`

## Installation

```bash
npm install @veloom/sdk
# or
pnpm add @veloom/sdk
```

## Usage

```typescript
import { VeloomClient } from '@veloom/sdk';

const client = new VeloomClient({
  baseUrl: '{$siteUrl}',
  token: process.env.VELOOM_TOKEN,
});

const [posts, menus, site] = await Promise.all([
  client.getPosts(),
  client.getMenus(),
  client.getSite(),
]);
```

## Re-generating

```bash
wp veloom sdk export --output=./src/veloom-sdk.ts
wp veloom sdk export --format=zod --output=./src/veloom-schemas.ts
```

MARKDOWN;
    }
}
