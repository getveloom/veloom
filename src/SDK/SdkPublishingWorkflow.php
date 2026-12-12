<?php

declare(strict_types=1);

namespace Veloom\SDK;

/**
 * First-class SDK publishing workflow generator.
 *
 * Produces complete, ready-to-deploy CI/CD publishing pipelines and
 * example app scaffolds for Next.js, Nuxt 3, and Astro — generated
 * from the live veloom OpenAPI document and served via REST.
 *
 * Each workflow artifact includes:
 *  - GitHub Actions pipeline (build → typecheck → publish to npm with provenance)
 *  - Framework-specific env variable template (.env.local.example)
 *  - veloom webhook handler for ISR/revalidation
 *  - Deployment configuration (vercel.json / nuxt.config / astro.config)
 *  - README with step-by-step setup instructions
 */
final class SdkPublishingWorkflow
{
    // -----------------------------------------------------------------------
    // Next.js
    // -----------------------------------------------------------------------

    /**
     * Complete GitHub Actions workflow for publishing @veloom/next + example app.
     *
     * @param array<string, mixed> $openApiDocument
     */
    public function generateNextjsPublishWorkflow(array $openApiDocument): string
    {
        $version = (string) ($openApiDocument['info']['version'] ?? '1.0.0-beta.2');

        return 'name: Publish @veloom/next + Deploy Example App' . "\n" . "\n" . 'on:' . "\n" . '  push:' . "\n"
            . '    tags:' . "\n" . '      - \'sdk-v*\'' . "\n" . '  workflow_dispatch:' . "\n" . '    inputs:'
            . "\n" . '      deploy_example:' . "\n" . '        description: \'Deploy example app to Vercel\''
            . "\n" . '        type: boolean' . "\n" . '        default: true' . "\n" . "\n" . 'jobs:' . "\n"
            . '  publish-sdk:' . "\n" . '    name: Build & publish @veloom/next' . "\n"
            . '    runs-on: ubuntu-latest' . "\n" . '    permissions:' . "\n" . '      contents: read' . "\n"
            . '      id-token: write' . "\n" . "\n" . '    steps:' . "\n" . '      - uses: actions/checkout@v4'
            . "\n" . "\n" . '      - uses: actions/setup-node@v4' . "\n" . '        with:' . "\n"
            . '          node-version: \'20\'' . "\n" . '          registry-url: \'https://registry.npmjs.org\''
            . "\n" . "\n" . '      - run: npm ci' . "\n" . '      - run: npm run typecheck' . "\n"
            . '      - run: npm run build' . "\n" . "\n" . '      - name: Publish to npm' . "\n"
            . '        run: npm publish --provenance --access public' . "\n" . '        env:' . "\n"
            . '          NODE_AUTH_TOKEN: ${{ secrets.NPM_TOKEN }}' . "\n" . "\n" . '  deploy-example:' . "\n"
            . '    name: Deploy Next.js example app' . "\n" . '    runs-on: ubuntu-latest' . "\n"
            . '    needs: publish-sdk' . "\n" . '    if: github.event.inputs.deploy_example != \'false\'' . "\n"
            . "\n" . '    steps:' . "\n" . '      - uses: actions/checkout@v4' . "\n" . "\n"
            . '      - uses: actions/setup-node@v4' . "\n" . '        with:' . "\n"
            . '          node-version: \'20\'' . "\n" . "\n" . '      - name: Install dependencies' . "\n"
            . '        working-directory: examples/nextjs' . "\n" . '        run: npm ci' . "\n" . "\n"
            . '      - name: Typecheck example' . "\n" . '        working-directory: examples/nextjs' . "\n"
            . '        run: npm run typecheck' . "\n" . "\n" . '      - name: Build example' . "\n"
            . '        working-directory: examples/nextjs' . "\n" . '        run: npm run build' . "\n"
            . '        env:' . "\n" . '          VELOOM_API_URL: ${{ secrets.VELOOM_API_URL }}' . "\n"
            . '          VELOOM_TOKEN:   ${{ secrets.VELOOM_TOKEN }}' . "\n" . "\n"
            . '      - name: Deploy to Vercel' . "\n" . '        uses: amondnet/vercel-action@v25' . "\n"
            . '        with:' . "\n" . '          vercel-token:   ${{ secrets.VERCEL_TOKEN }}' . "\n"
            . '          vercel-org-id:  ${{ secrets.VERCEL_ORG_ID }}' . "\n"
            . '          vercel-project-id: ${{ secrets.VERCEL_PROJECT_ID_NEXTJS }}' . "\n"
            . '          working-directory: examples/nextjs' . "\n" . '          vercel-args: \'--prod\'';
    }

    /**
     * Complete Next.js App Router example app scaffold.
     *
     * @param array<string, mixed> $openApiDocument
     * @return array<string, string>  Map of relative file path → content
     */
    public function generateNextjsExampleApp(array $openApiDocument): array
    {
        $version = (string) ($openApiDocument['info']['version'] ?? '1.0.0-beta.2');
        $siteUrl = function_exists('home_url') ? rtrim((string) home_url('/'), '/') : 'https://cms.example.com';
        $siteName = function_exists('get_bloginfo') ? (string) get_bloginfo('name') : 'veloom Demo';

        return [
            'package.json' => json_encode([
                'name'         => 'veloom-nextjs-example',
                'version'      => '1.0.0',
                'private'      => true,
                'scripts'      => [
                    'dev'       => 'next dev',
                    'build'     => 'next build',
                    'start'     => 'next start',
                    'typecheck' => 'tsc --noEmit',
                ],
                'dependencies' => [
                    '@veloom/next' => '^' . $version,
                    '@veloom/sdk'  => '^' . $version,
                    'next'            => '^15.0.0',
                    'react'           => '^19.0.0',
                    'react-dom'       => '^19.0.0',
                ],
                'devDependencies' => [
                    '@types/node'  => '^22',
                    '@types/react' => '^19',
                    'typescript'   => '^5.4',
                ],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",

            '.env.local.example' => '# Copy to .env.local and fill in your values' . "\n" . 'VELOOM_API_URL='
                . ($siteUrl) . "\n" . 'VELOOM_TOKEN=your-bearer-token-here' . "\n" . "\n"
                . '# Optional: enable Next.js draft mode' . "\n" . 'VELOOM_PREVIEW_SECRET=your-preview-secret',

            'next.config.ts' => 'import type { NextConfig } from \'next\';' . "\n" . "\n"
                . 'const config: NextConfig = {' . "\n" . '  images: {' . "\n" . '    remotePatterns: [' . "\n"
                . '      {' . "\n" . '        protocol: \'https\',' . "\n"
                . '        hostname: new URL(process.env.VELOOM_API_URL ?? \'https://example.com\').hostname,'
                . "\n" . '      },' . "\n" . '    ],' . "\n" . '  },' . "\n" . '};' . "\n" . "\n"
                . 'export default config;',

            'app/layout.tsx' => 'import type { Metadata } from \'next\';' . "\n"
                . 'import { createveloomClient } from \'@veloom/next\';' . "\n"
                . 'import { veloomMetadata } from \'@veloom/next\';' . "\n" . "\n"
                . 'const client = createveloomClient();' . "\n" . "\n"
                . 'export async function generateMetadata(): Promise<Metadata> {' . "\n"
                . '  const site = await client.getSite().catch(() => null);' . "\n"
                . '  return veloomMetadata(site?.seoDefaults) ?? {' . "\n" . '    title: \'' . ($siteName)
                . '\',' . "\n" . '  };' . "\n" . '}' . "\n" . "\n"
                . 'export default function RootLayout({ children }: { children: React.ReactNode }) {' . "\n"
                . '  return (' . "\n" . '    <html lang="en">' . "\n" . '      <body>{children}</body>' . "\n"
                . '    </html>' . "\n" . '  );' . "\n" . '}',

            'app/page.tsx' => 'import { createveloomClient } from \'@veloom/next\';' . "\n" . "\n"
                . 'const client = createveloomClient();' . "\n" . "\n" . 'export const revalidate = 60;' . "\n"
                . "\n" . 'export default async function HomePage() {' . "\n"
                . '  const [postsRes, site] = await Promise.all([' . "\n"
                . '    client.listPosts({ per_page: 6 }).catch(() => null),' . "\n"
                . '    client.getSite().catch(() => null),' . "\n" . '  ]);' . "\n" . "\n"
                . '  const posts = Array.isArray(postsRes?.data)' . "\n" . '    ? postsRes.data' . "\n"
                . '    : Array.isArray(postsRes) ? postsRes : [];' . "\n" . "\n" . '  return (' . "\n"
                . '    <main>' . "\n" . '      <h1>{site?.meta?.name ?? \'veloom Demo\'}</h1>' . "\n"
                . '      <p>{site?.meta?.description}</p>' . "\n" . '      <ul>' . "\n"
                . '        {posts.map((post: { id: number; slug: string; title: string }) => (' . "\n"
                . '          <li key={post.id}>' . "\n"
                . '            <a href={`/posts/${post.slug}`}>{post.title}</a>' . "\n" . '          </li>'
                . "\n" . '        ))}' . "\n" . '      </ul>' . "\n" . '    </main>' . "\n" . '  );' . "\n"
                . '}',

            'app/posts/[slug]/page.tsx' => 'import { generatePostStaticParams, createveloomClient, veloomMetadata } from \'@veloom/next\';'
                . "\n" . 'import type { Metadata } from \'next\';' . "\n" . "\n"
                . 'export { generatePostStaticParams as generateStaticParams };' . "\n"
                . 'export const revalidate = 60;' . "\n" . "\n" . 'const client = createveloomClient();' . "\n"
                . "\n" . 'interface Props { params: Promise<{ slug: string }> }' . "\n" . "\n"
                . 'export async function generateMetadata({ params }: Props): Promise<Metadata> {' . "\n"
                . '  const { slug } = await params;' . "\n"
                . '  const posts = await client.listPosts({ slug }).catch(() => null);' . "\n"
                . '  const post = Array.isArray(posts?.data) ? posts.data[0] : null;' . "\n"
                . '  return veloomMetadata(post?.seo) ?? {};' . "\n" . '}' . "\n" . "\n"
                . 'export default async function PostPage({ params }: Props) {' . "\n"
                . '  const { slug } = await params;' . "\n"
                . '  const posts = await client.listPosts({ slug }).catch(() => null);' . "\n"
                . '  const post = Array.isArray(posts?.data) ? posts.data[0] : null;' . "\n" . "\n"
                . '  if (!post) return <main><h1>Post not found</h1></main>;' . "\n" . "\n" . '  return ('
                . "\n" . '    <main>' . "\n" . '      <h1>{post.title}</h1>' . "\n"
                . '      <p>{post.excerpt}</p>' . "\n"
                . '      {(post.content ?? []).map((block: { type: string; props?: Record<string, unknown> }, i: number) => ('
                . "\n" . '        <div key={i} data-block={block.type}>' . "\n"
                . '          {block.type === \'paragraph\' && <p>{String(block.props?.content ?? \'\')}</p>}'
                . "\n"
                . '          {block.type === \'heading\' && <h2>{String(block.props?.content ?? \'\')}</h2>}'
                . "\n" . '        </div>' . "\n" . '      ))}' . "\n" . '    </main>' . "\n" . '  );' . "\n"
                . '}',

            'app/api/revalidate/route.ts' => 'import { revalidateveloom } from \'@veloom/next\';' . "\n"
                . 'import { revalidatePath } from \'next/cache\';' . "\n"
                . 'import type { NextRequest } from \'next/server\';' . "\n" . "\n"
                . 'export async function POST(req: NextRequest) {' . "\n"
                . '  const body = await req.json().catch(() => null);' . "\n" . '  if (!body?.resource?.slug) {'
                . "\n" . '    return Response.json({ error: \'missing slug\' }, { status: 400 });' . "\n"
                . '  }' . "\n" . "\n"
                . '  await revalidateveloom(body.resource.slug, undefined, revalidatePath);' . "\n" . "\n"
                . '  return Response.json({ revalidated: true, slug: body.resource.slug });' . "\n" . '}',

            'vercel.json' => json_encode([
                'framework' => 'nextjs',
                'env'       => [
                    'VELOOM_API_URL' => ['value' => $siteUrl],
                ],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",

            'README.md' => $this->generateExampleReadme('Next.js', $siteUrl, $version),
        ];
    }

    // -----------------------------------------------------------------------
    // Nuxt 3
    // -----------------------------------------------------------------------

    /**
     * @param array<string, mixed> $openApiDocument
     */
    public function generateNuxtPublishWorkflow(array $openApiDocument): string
    {
        $version = (string) ($openApiDocument['info']['version'] ?? '1.0.0-beta.2');

        return 'name: Publish @veloom/nuxt + Deploy Example App' . "\n" . "\n" . 'on:' . "\n" . '  push:' . "\n"
            . '    tags:' . "\n" . '      - \'sdk-v*\'' . "\n" . '  workflow_dispatch:' . "\n" . "\n" . 'jobs:'
            . "\n" . '  publish-sdk:' . "\n" . '    name: Build & publish @veloom/nuxt' . "\n"
            . '    runs-on: ubuntu-latest' . "\n" . '    permissions:' . "\n" . '      contents: read' . "\n"
            . '      id-token: write' . "\n" . "\n" . '    steps:' . "\n" . '      - uses: actions/checkout@v4'
            . "\n" . "\n" . '      - uses: actions/setup-node@v4' . "\n" . '        with:' . "\n"
            . '          node-version: \'20\'' . "\n" . '          registry-url: \'https://registry.npmjs.org\''
            . "\n" . "\n" . '      - run: npm ci' . "\n" . '      - run: npm run build' . "\n" . "\n"
            . '      - run: npm publish --provenance --access public' . "\n" . '        env:' . "\n"
            . '          NODE_AUTH_TOKEN: ${{ secrets.NPM_TOKEN }}' . "\n" . "\n" . '  deploy-example:' . "\n"
            . '    name: Deploy Nuxt 3 example app' . "\n" . '    runs-on: ubuntu-latest' . "\n"
            . '    needs: publish-sdk' . "\n" . "\n" . '    steps:' . "\n" . '      - uses: actions/checkout@v4'
            . "\n" . '      - uses: actions/setup-node@v4' . "\n" . '        with:' . "\n"
            . '          node-version: \'20\'' . "\n" . "\n" . '      - run: npm ci' . "\n"
            . '        working-directory: examples/nuxt' . "\n" . "\n" . '      - run: npm run build' . "\n"
            . '        working-directory: examples/nuxt' . "\n" . '        env:' . "\n"
            . '          NUXT_PUBLIC_VELOOM_API_URL: ${{ secrets.VELOOM_API_URL }}' . "\n"
            . '          NUXT_PUBLIC_VELOOM_TOKEN:   ${{ secrets.VELOOM_TOKEN }}' . "\n" . "\n"
            . '      - name: Deploy to Vercel' . "\n" . '        uses: amondnet/vercel-action@v25' . "\n"
            . '        with:' . "\n" . '          vercel-token:      ${{ secrets.VERCEL_TOKEN }}' . "\n"
            . '          vercel-org-id:     ${{ secrets.VERCEL_ORG_ID }}' . "\n"
            . '          vercel-project-id: ${{ secrets.VERCEL_PROJECT_ID_NUXT }}' . "\n"
            . '          working-directory: examples/nuxt' . "\n" . '          vercel-args: \'--prod\'';
    }

    /**
     * @param array<string, mixed> $openApiDocument
     * @return array<string, string>
     */
    public function generateNuxtExampleApp(array $openApiDocument): array
    {
        $version = (string) ($openApiDocument['info']['version'] ?? '1.0.0-beta.2');
        $siteUrl = function_exists('home_url') ? rtrim((string) home_url('/'), '/') : 'https://cms.example.com';

        return [
            'package.json' => json_encode([
                'name'    => 'veloom-nuxt-example',
                'version' => '1.0.0',
                'private' => true,
                'scripts' => ['dev' => 'nuxt dev', 'build' => 'nuxt build', 'generate' => 'nuxt generate'],
                'dependencies' => [
                    '@veloom/nuxt' => '^' . $version,
                    '@veloom/sdk'  => '^' . $version,
                    'nuxt'            => '^3.13.0',
                ],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",

            '.env.example' => 'NUXT_PUBLIC_VELOOM_API_URL=' . ($siteUrl) . "\n"
                . 'NUXT_PUBLIC_VELOOM_TOKEN=your-bearer-token-here',

            'nuxt.config.ts' => 'export default defineNuxtConfig({' . "\n" . '  modules: [\'@veloom/nuxt\'],'
                . "\n" . "\n" . '  veloom: {' . "\n"
                . '    apiUrl: process.env.NUXT_PUBLIC_VELOOM_API_URL ?? \'' . ($siteUrl) . '\',' . "\n"
                . '    token:  process.env.NUXT_PUBLIC_VELOOM_TOKEN  ?? \'\',' . "\n" . '  },' . "\n" . "\n"
                . '  runtimeConfig: {' . "\n" . '    public: {' . "\n"
                . '      veloomApiUrl: process.env.NUXT_PUBLIC_VELOOM_API_URL ?? \'' . ($siteUrl) . '\',' . "\n"
                . '    },' . "\n" . '  },' . "\n" . '});',

            'pages/index.vue' => '<script setup lang="ts">' . "\n" . 'const { data: site }  = useSite();' . "\n"
                . 'const { data: posts } = usePosts({ per_page: 6 });' . "\n" . '</script>' . "\n" . "\n"
                . '<template>' . "\n" . '  <main>' . "\n" . '    <h1>{{ site?.meta?.name }}</h1>' . "\n"
                . '    <p>{{ site?.meta?.description }}</p>' . "\n" . '    <ul>' . "\n"
                . '      <li v-for="post in posts?.data ?? []" :key="post.id">' . "\n"
                . '        <NuxtLink :to="`/posts/${post.slug}`">{{ post.title }}</NuxtLink>' . "\n"
                . '      </li>' . "\n" . '    </ul>' . "\n" . '  </main>' . "\n" . '</template>',

            'pages/posts/[slug].vue' => '<script setup lang="ts">' . "\n" . 'const route   = useRoute();' . "\n"
                . 'const { data } = usePosts({ slug: route.params.slug as string, per_page: 1 });' . "\n"
                . 'const post    = computed(() => data.value?.data?.[0] ?? null);' . "\n" . "\n"
                . 'useHead(() => ({' . "\n" . '  title: post.value?.seo?.title ?? post.value?.title ?? \'\','
                . "\n" . '  meta:  [{ name: \'description\', content: post.value?.seo?.description ?? \'\' }],'
                . "\n" . '}));' . "\n" . '</script>' . "\n" . "\n" . '<template>' . "\n"
                . '  <main v-if="post">' . "\n" . '    <h1>{{ post.title }}</h1>' . "\n"
                . '    <p>{{ post.excerpt }}</p>' . "\n" . '  </main>' . "\n"
                . '  <main v-else><p>Post not found.</p></main>' . "\n" . '</template>',

            'README.md' => $this->generateExampleReadme('Nuxt 3', $siteUrl, $version),
        ];
    }

    // -----------------------------------------------------------------------
    // Astro
    // -----------------------------------------------------------------------

    /**
     * @param array<string, mixed> $openApiDocument
     */
    public function generateAstroPublishWorkflow(array $openApiDocument): string
    {
        $version = (string) ($openApiDocument['info']['version'] ?? '1.0.0-beta.2');

        return 'name: Publish @veloom/astro + Deploy Example App' . "\n" . "\n" . 'on:' . "\n" . '  push:'
            . "\n" . '    tags:' . "\n" . '      - \'sdk-v*\'' . "\n" . '  workflow_dispatch:' . "\n" . "\n"
            . 'jobs:' . "\n" . '  publish-sdk:' . "\n" . '    name: Build & publish @veloom/astro' . "\n"
            . '    runs-on: ubuntu-latest' . "\n" . '    permissions:' . "\n" . '      contents: read' . "\n"
            . '      id-token: write' . "\n" . "\n" . '    steps:' . "\n" . '      - uses: actions/checkout@v4'
            . "\n" . "\n" . '      - uses: actions/setup-node@v4' . "\n" . '        with:' . "\n"
            . '          node-version: \'20\'' . "\n" . '          registry-url: \'https://registry.npmjs.org\''
            . "\n" . "\n" . '      - run: npm ci' . "\n" . '      - run: npm run build' . "\n" . "\n"
            . '      - run: npm publish --provenance --access public' . "\n" . '        env:' . "\n"
            . '          NODE_AUTH_TOKEN: ${{ secrets.NPM_TOKEN }}' . "\n" . "\n" . '  deploy-example:' . "\n"
            . '    name: Deploy Astro example app' . "\n" . '    runs-on: ubuntu-latest' . "\n"
            . '    needs: publish-sdk' . "\n" . "\n" . '    steps:' . "\n" . '      - uses: actions/checkout@v4'
            . "\n" . '      - uses: actions/setup-node@v4' . "\n" . '        with:' . "\n"
            . '          node-version: \'20\'' . "\n" . "\n" . '      - run: npm ci' . "\n"
            . '        working-directory: examples/astro' . "\n" . "\n" . '      - run: npm run build' . "\n"
            . '        working-directory: examples/astro' . "\n" . '        env:' . "\n"
            . '          VELOOM_API_URL: ${{ secrets.VELOOM_API_URL }}' . "\n"
            . '          VELOOM_TOKEN:   ${{ secrets.VELOOM_TOKEN }}' . "\n" . "\n"
            . '      - name: Deploy to Vercel' . "\n" . '        uses: amondnet/vercel-action@v25' . "\n"
            . '        with:' . "\n" . '          vercel-token:      ${{ secrets.VERCEL_TOKEN }}' . "\n"
            . '          vercel-org-id:     ${{ secrets.VERCEL_ORG_ID }}' . "\n"
            . '          vercel-project-id: ${{ secrets.VERCEL_PROJECT_ID_ASTRO }}' . "\n"
            . '          working-directory: examples/astro' . "\n" . '          vercel-args: \'--prod\'';
    }

    /**
     * @param array<string, mixed> $openApiDocument
     * @return array<string, string>
     */
    public function generateAstroExampleApp(array $openApiDocument): array
    {
        $version = (string) ($openApiDocument['info']['version'] ?? '1.0.0-beta.2');
        $siteUrl = function_exists('home_url') ? rtrim((string) home_url('/'), '/') : 'https://cms.example.com';

        return [
            'package.json' => json_encode([
                'name'    => 'veloom-astro-example',
                'version' => '1.0.0',
                'private' => true,
                'type'    => 'module',
                'scripts' => ['dev' => 'astro dev', 'build' => 'astro build', 'preview' => 'astro preview'],
                'dependencies' => [
                    '@veloom/astro' => '^' . $version,
                    '@veloom/sdk'   => '^' . $version,
                    'astro'            => '^5.0.0',
                ],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",

            '.env.example' => 'VELOOM_API_URL=' . ($siteUrl) . "\n" . 'VELOOM_TOKEN=your-bearer-token-here',

            'astro.config.mjs' => 'import { defineConfig } from \'astro/config\';' . "\n"
                . 'import veloom from \'@veloom/astro\';' . "\n" . "\n" . 'export default defineConfig({' . "\n"
                . '  integrations: [' . "\n" . '    veloom({' . "\n"
                . '      apiUrl: import.meta.env.VELOOM_API_URL ?? \'' . ($siteUrl) . '\',' . "\n"
                . '      token:  import.meta.env.VELOOM_TOKEN  ?? \'\',' . "\n" . '    }),' . "\n" . '  ],'
                . "\n" . '  output: \'static\',' . "\n" . '});',

            'src/content/config.ts' => 'import { defineCollection, z } from \'astro:content\';' . "\n"
                . 'import { veloomLoader } from \'@veloom/astro\';' . "\n" . "\n"
                . 'export const collections = {' . "\n" . '  posts: defineCollection({' . "\n"
                . '    loader: veloomLoader({ contentType: \'posts\', perPage: 100 }),' . "\n"
                . '    schema: z.object({' . "\n" . '      id:      z.number(),' . "\n"
                . '      slug:    z.string(),' . "\n" . '      title:   z.string(),' . "\n"
                . '      excerpt: z.string().optional(),' . "\n" . '    }).passthrough(),' . "\n" . '  }),'
                . "\n" . '};',

            'src/pages/index.astro' => '---' . "\n" . 'import { getCollection } from \'astro:content\';' . "\n"
                . 'const posts = await getCollection(\'posts\');' . "\n" . '---' . "\n" . '<html lang="en">'
                . "\n" . '  <head><meta charset="utf-8" /><title>veloom + Astro</title></head>' . "\n"
                . '  <body>' . "\n" . '    <h1>veloom + Astro</h1>' . "\n" . '    <ul>' . "\n"
                . '      {posts.map(post => (' . "\n"
                . '        <li><a href={`/posts/${post.data.slug}`}>{post.data.title}</a></li>' . "\n"
                . '      ))}' . "\n" . '    </ul>' . "\n" . '  </body>' . "\n" . '</html>',

            'src/pages/posts/[slug].astro' => '---' . "\n"
                . 'import { getCollection, getEntry } from \'astro:content\';' . "\n" . "\n"
                . 'export async function getStaticPaths() {' . "\n"
                . '  const posts = await getCollection(\'posts\');' . "\n"
                . '  return posts.map(post => ({ params: { slug: post.data.slug } }));' . "\n" . '}' . "\n"
                . "\n" . 'const { slug } = Astro.params;' . "\n"
                . 'const posts = await getCollection(\'posts\', p => p.data.slug === slug);' . "\n"
                . 'const post  = posts[0]?.data;' . "\n" . '---' . "\n" . '<html lang="en">' . "\n" . '  <head>'
                . "\n" . '    <meta charset="utf-8" />' . "\n"
                . '    <title>{post?.title ?? \'Not found\'}</title>' . "\n" . '  </head>' . "\n" . '  <body>'
                . "\n" . '    {post ? (' . "\n" . '      <main>' . "\n" . '        <h1>{post.title}</h1>' . "\n"
                . '        <p>{post.excerpt}</p>' . "\n" . '      </main>' . "\n" . '    ) : (' . "\n"
                . '      <main><h1>Post not found</h1></main>' . "\n" . '    )}' . "\n" . '  </body>' . "\n"
                . '</html>',

            'README.md' => $this->generateExampleReadme('Astro', $siteUrl, $version),
        ];
    }

    // -----------------------------------------------------------------------
    // Shared helpers
    // -----------------------------------------------------------------------

    private function generateExampleReadme(string $framework, string $siteUrl, string $version): string
    {
        $frameworkLower = strtolower($framework);

        return '# veloom + ' . ($framework) . ' Example App' . "\n" . "\n" . 'A complete, production-ready '
            . ($framework) . ' example app powered by the veloom headless WordPress API.' . "\n" . "\n"
            . '**veloom API version:** `' . ($version) . '`  ' . "\n" . '**CMS endpoint:** `' . ($siteUrl) . '`'
            . "\n" . "\n" . '## Quick start' . "\n" . "\n" . '```bash' . "\n"
            . 'cp .env.example .env.local    # or .env for Nuxt/Astro' . "\n"
            . '# Fill in VELOOM_API_URL and VELOOM_TOKEN' . "\n" . 'npm install' . "\n" . 'npm run dev' . "\n"
            . '```' . "\n" . "\n" . '## Environment variables' . "\n" . "\n" . '| Variable | Description |'
            . "\n" . '|---|---|' . "\n" . '| `VELOOM_API_URL` | Your WordPress site URL |' . "\n"
            . '| `VELOOM_TOKEN` | veloom bearer token |' . "\n" . "\n" . '## Re-generate the SDK' . "\n" . "\n"
            . '```bash' . "\n" . '# From your WordPress install' . "\n"
            . 'wp veloom sdk export --output=./src/lib/veloom-sdk.ts' . "\n" . 'wp veloom sdk export --format='
            . ($frameworkLower) . ' --output=./src/lib/veloom-integration.ts' . "\n" . '```' . "\n" . "\n"
            . '## Deploy' . "\n" . "\n"
            . 'This example is pre-configured for Vercel. Set the environment variables in your project' . "\n"
            . 'settings and run `vercel --prod`.' . "\n" . "\n" . '## Learn more' . "\n" . "\n"
            . '- [veloom documentation](https://veloom.dev/docs)' . "\n"
            . '- [veloom API reference](https://veloom.dev/docs/api)';
    }
}
