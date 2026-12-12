<?php

declare(strict_types=1);

namespace Veloom\SDK;

/**
 * Generates the npm package scaffold for publishing the veloom TypeScript SDK.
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
            'description' => 'Auto-generated TypeScript SDK for the veloom headless WordPress API.',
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
        return 'name: Publish @veloom/sdk to npm' . "\n" . "\n" . 'on:' . "\n" . '  push:' . "\n" . '    tags:'
            . "\n" . '      - \'sdk-v*\'' . "\n" . "\n" . 'jobs:' . "\n" . '  publish:' . "\n"
            . '    name: Build and publish SDK' . "\n" . '    runs-on: ubuntu-latest' . "\n"
            . '    permissions:' . "\n" . '      contents: read' . "\n"
            . '      id-token: write   # Required for npm provenance' . "\n" . "\n" . '    steps:' . "\n"
            . '      - name: Checkout' . "\n" . '        uses: actions/checkout@v4' . "\n" . "\n"
            . '      - name: Set up Node.js' . "\n" . '        uses: actions/setup-node@v4' . "\n"
            . '        with:' . "\n" . '          node-version: \'20\'' . "\n"
            . '          registry-url: \'https://registry.npmjs.org\'' . "\n" . "\n"
            . '      - name: Install dependencies' . "\n" . '        run: npm ci' . "\n" . "\n"
            . '      - name: Typecheck' . "\n" . '        run: npm run typecheck' . "\n" . "\n"
            . '      - name: Build' . "\n" . '        run: npm run build' . "\n" . "\n"
            . '      - name: Publish to npm' . "\n" . '        run: npm publish --provenance --access public'
            . "\n" . '        env:' . "\n" . '          NODE_AUTH_TOKEN: ${{ secrets.NPM_TOKEN }}';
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

        return '# @veloom/sdk' . "\n" . "\n"
            . 'Auto-generated TypeScript SDK for the [veloom](https://veloom.dev) headless WordPress API.'
            . "\n" . "\n" . '**API version:** `' . ($version) . '`' . "\n" . "\n" . '## Installation' . "\n"
            . "\n" . '```bash' . "\n" . 'npm install @veloom/sdk' . "\n" . '# or' . "\n"
            . 'pnpm add @veloom/sdk' . "\n" . '```' . "\n" . "\n" . '## Usage' . "\n" . "\n" . '```typescript'
            . "\n" . 'import { veloomClient } from \'@veloom/sdk\';' . "\n" . "\n"
            . 'const client = new veloomClient({' . "\n" . '  baseUrl: \'' . ($siteUrl) . '\',' . "\n"
            . '  token: process.env.VELOOM_TOKEN,' . "\n" . '});' . "\n" . "\n"
            . 'const [posts, menus, site] = await Promise.all([' . "\n" . '  client.getPosts(),' . "\n"
            . '  client.getMenus(),' . "\n" . '  client.getSite(),' . "\n" . ']);' . "\n" . '```' . "\n" . "\n"
            . '## Re-generating' . "\n" . "\n" . '```bash' . "\n"
            . 'wp veloom sdk export --output=./src/veloom-sdk.ts' . "\n"
            . 'wp veloom sdk export --format=zod --output=./src/veloom-schemas.ts' . "\n" . '```' . "\n";
    }
}
