<?php

declare(strict_types=1);

namespace TypeBlock\SDK;

/**
 * Generates the npm package scaffold for publishing the TypeBlock TypeScript SDK.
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
            'name'        => '@typeblock/sdk',
            'version'     => $version,
            'description' => 'Auto-generated TypeScript SDK for the TypeBlock headless WordPress API.',
            'keywords'    => ['typeblock', 'wordpress', 'headless', 'sdk', 'typescript'],
            'homepage'    => 'https://typeblock.dev',
            'repository'  => ['type' => 'git', 'url' => 'https://github.com/typeblock/typeblock'],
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
            '_typeblockApiUrl'     => $siteUrl . '/wp-json/typeblock/v1',
            '_typeblockApiVersion' => $version,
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
name: Publish @typeblock/sdk to npm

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
# @typeblock/sdk

Auto-generated TypeScript SDK for the [TypeBlock](https://typeblock.dev) headless WordPress API.

**API version:** `{$version}`

## Installation

```bash
npm install @typeblock/sdk
# or
pnpm add @typeblock/sdk
```

## Usage

```typescript
import { TypeBlockClient } from '@typeblock/sdk';

const client = new TypeBlockClient({
  baseUrl: '{$siteUrl}',
  token: process.env.TYPEBLOCK_TOKEN,
});

const [posts, menus, site] = await Promise.all([
  client.getPosts(),
  client.getMenus(),
  client.getSite(),
]);
```

## Re-generating

```bash
wp typeblock sdk export --output=./src/typeblock-sdk.ts
wp typeblock sdk export --format=zod --output=./src/typeblock-schemas.ts
```

MARKDOWN;
    }
}
