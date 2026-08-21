<?php

declare(strict_types=1);

namespace TypeBlock\SDK;

/**
 * First-class SDK publishing workflow generator.
 *
 * Produces complete, ready-to-deploy CI/CD publishing pipelines and
 * example app scaffolds for Next.js, Nuxt 3, and Astro — generated
 * from the live TypeBlock OpenAPI document and served via REST.
 *
 * Each workflow artifact includes:
 *  - GitHub Actions pipeline (build → typecheck → publish to npm with provenance)
 *  - Framework-specific env variable template (.env.local.example)
 *  - TypeBlock webhook handler for ISR/revalidation
 *  - Deployment configuration (vercel.json / nuxt.config / astro.config)
 *  - README with step-by-step setup instructions
 */
final class SdkPublishingWorkflow
{
    // -----------------------------------------------------------------------
    // Next.js
    // -----------------------------------------------------------------------

    /**
     * Complete GitHub Actions workflow for publishing @typeblock/next + example app.
     *
     * @param array<string, mixed> $openApiDocument
     */
    public function generateNextjsPublishWorkflow(array $openApiDocument): string
    {
        $version = (string) ($openApiDocument['info']['version'] ?? '1.1.0');

        return <<<YAML
name: Publish @typeblock/next + Deploy Example App

on:
  push:
    tags:
      - 'sdk-v*'
  workflow_dispatch:
    inputs:
      deploy_example:
        description: 'Deploy example app to Vercel'
        type: boolean
        default: true

jobs:
  publish-sdk:
    name: Build & publish @typeblock/next
    runs-on: ubuntu-latest
    permissions:
      contents: read
      id-token: write

    steps:
      - uses: actions/checkout@v4

      - uses: actions/setup-node@v4
        with:
          node-version: '20'
          registry-url: 'https://registry.npmjs.org'

      - run: npm ci
      - run: npm run typecheck
      - run: npm run build

      - name: Publish to npm
        run: npm publish --provenance --access public
        env:
          NODE_AUTH_TOKEN: \${{ secrets.NPM_TOKEN }}

  deploy-example:
    name: Deploy Next.js example app
    runs-on: ubuntu-latest
    needs: publish-sdk
    if: github.event.inputs.deploy_example != 'false'

    steps:
      - uses: actions/checkout@v4

      - uses: actions/setup-node@v4
        with:
          node-version: '20'

      - name: Install dependencies
        working-directory: examples/nextjs
        run: npm ci

      - name: Typecheck example
        working-directory: examples/nextjs
        run: npm run typecheck

      - name: Build example
        working-directory: examples/nextjs
        run: npm run build
        env:
          TYPEBLOCK_API_URL: \${{ secrets.TYPEBLOCK_API_URL }}
          TYPEBLOCK_TOKEN:   \${{ secrets.TYPEBLOCK_TOKEN }}

      - name: Deploy to Vercel
        uses: amondnet/vercel-action@v25
        with:
          vercel-token:   \${{ secrets.VERCEL_TOKEN }}
          vercel-org-id:  \${{ secrets.VERCEL_ORG_ID }}
          vercel-project-id: \${{ secrets.VERCEL_PROJECT_ID_NEXTJS }}
          working-directory: examples/nextjs
          vercel-args: '--prod'
YAML;
    }

    /**
     * Complete Next.js App Router example app scaffold.
     *
     * @param array<string, mixed> $openApiDocument
     * @return array<string, string>  Map of relative file path → content
     */
    public function generateNextjsExampleApp(array $openApiDocument): array
    {
        $version = (string) ($openApiDocument['info']['version'] ?? '1.1.0');
        $siteUrl = function_exists('home_url') ? rtrim((string) home_url('/'), '/') : 'https://cms.example.com';
        $siteName = function_exists('get_bloginfo') ? (string) get_bloginfo('name') : 'TypeBlock Demo';

        return [
            'package.json' => json_encode([
                'name'         => 'typeblock-nextjs-example',
                'version'      => '1.1.0',
                'private'      => true,
                'scripts'      => [
                    'dev'       => 'next dev',
                    'build'     => 'next build',
                    'start'     => 'next start',
                    'typecheck' => 'tsc --noEmit',
                ],
                'dependencies' => [
                    '@typeblock/next' => '^' . $version,
                    '@typeblock/sdk'  => '^' . $version,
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

            '.env.local.example' => <<<ENV
# Copy to .env.local and fill in your values
TYPEBLOCK_API_URL={$siteUrl}
TYPEBLOCK_TOKEN=your-bearer-token-here

# Optional: enable Next.js draft mode
TYPEBLOCK_PREVIEW_SECRET=your-preview-secret
ENV,

            'next.config.ts' => <<<'TS'
import type { NextConfig } from 'next';

const config: NextConfig = {
  images: {
    remotePatterns: [
      {
        protocol: 'https',
        hostname: new URL(process.env.TYPEBLOCK_API_URL ?? 'https://example.com').hostname,
      },
    ],
  },
};

export default config;
TS,

            'app/layout.tsx' => <<<TS
import type { Metadata } from 'next';
import { createTypeBlockClient } from '@typeblock/next';
import { typeblockMetadata } from '@typeblock/next';

const client = createTypeBlockClient();

export async function generateMetadata(): Promise<Metadata> {
  const site = await client.getSite().catch(() => null);
  return typeblockMetadata(site?.seoDefaults) ?? {
    title: '{$siteName}',
  };
}

export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="en">
      <body>{children}</body>
    </html>
  );
}
TS,

            'app/page.tsx' => <<<'TS'
import { createTypeBlockClient } from '@typeblock/next';

const client = createTypeBlockClient();

export const revalidate = 60;

export default async function HomePage() {
  const [postsRes, site] = await Promise.all([
    client.listPosts({ per_page: 6 }).catch(() => null),
    client.getSite().catch(() => null),
  ]);

  const posts = Array.isArray(postsRes?.data)
    ? postsRes.data
    : Array.isArray(postsRes) ? postsRes : [];

  return (
    <main>
      <h1>{site?.meta?.name ?? 'TypeBlock Demo'}</h1>
      <p>{site?.meta?.description}</p>
      <ul>
        {posts.map((post: { id: number; slug: string; title: string }) => (
          <li key={post.id}>
            <a href={`/posts/${post.slug}`}>{post.title}</a>
          </li>
        ))}
      </ul>
    </main>
  );
}
TS,

            'app/posts/[slug]/page.tsx' => <<<'TS'
import { generatePostStaticParams, createTypeBlockClient, typeblockMetadata } from '@typeblock/next';
import type { Metadata } from 'next';

export { generatePostStaticParams as generateStaticParams };
export const revalidate = 60;

const client = createTypeBlockClient();

interface Props { params: Promise<{ slug: string }> }

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { slug } = await params;
  const posts = await client.listPosts({ slug }).catch(() => null);
  const post = Array.isArray(posts?.data) ? posts.data[0] : null;
  return typeblockMetadata(post?.seo) ?? {};
}

export default async function PostPage({ params }: Props) {
  const { slug } = await params;
  const posts = await client.listPosts({ slug }).catch(() => null);
  const post = Array.isArray(posts?.data) ? posts.data[0] : null;

  if (!post) return <main><h1>Post not found</h1></main>;

  return (
    <main>
      <h1>{post.title}</h1>
      <p>{post.excerpt}</p>
      {(post.content ?? []).map((block: { type: string; props?: Record<string, unknown> }, i: number) => (
        <div key={i} data-block={block.type}>
          {block.type === 'paragraph' && <p>{String(block.props?.content ?? '')}</p>}
          {block.type === 'heading' && <h2>{String(block.props?.content ?? '')}</h2>}
        </div>
      ))}
    </main>
  );
}
TS,

            'app/api/revalidate/route.ts' => <<<'TS'
import { revalidateTypeBlock } from '@typeblock/next';
import { revalidatePath } from 'next/cache';
import type { NextRequest } from 'next/server';

export async function POST(req: NextRequest) {
  const body = await req.json().catch(() => null);
  if (!body?.resource?.slug) {
    return Response.json({ error: 'missing slug' }, { status: 400 });
  }

  await revalidateTypeBlock(body.resource.slug, undefined, revalidatePath);

  return Response.json({ revalidated: true, slug: body.resource.slug });
}
TS,

            'vercel.json' => json_encode([
                'framework' => 'nextjs',
                'env'       => [
                    'TYPEBLOCK_API_URL' => ['value' => $siteUrl],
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
        $version = (string) ($openApiDocument['info']['version'] ?? '1.1.0');

        return <<<YAML
name: Publish @typeblock/nuxt + Deploy Example App

on:
  push:
    tags:
      - 'sdk-v*'
  workflow_dispatch:

jobs:
  publish-sdk:
    name: Build & publish @typeblock/nuxt
    runs-on: ubuntu-latest
    permissions:
      contents: read
      id-token: write

    steps:
      - uses: actions/checkout@v4

      - uses: actions/setup-node@v4
        with:
          node-version: '20'
          registry-url: 'https://registry.npmjs.org'

      - run: npm ci
      - run: npm run build

      - run: npm publish --provenance --access public
        env:
          NODE_AUTH_TOKEN: \${{ secrets.NPM_TOKEN }}

  deploy-example:
    name: Deploy Nuxt 3 example app
    runs-on: ubuntu-latest
    needs: publish-sdk

    steps:
      - uses: actions/checkout@v4
      - uses: actions/setup-node@v4
        with:
          node-version: '20'

      - run: npm ci
        working-directory: examples/nuxt

      - run: npm run build
        working-directory: examples/nuxt
        env:
          NUXT_PUBLIC_TYPEBLOCK_API_URL: \${{ secrets.TYPEBLOCK_API_URL }}
          NUXT_PUBLIC_TYPEBLOCK_TOKEN:   \${{ secrets.TYPEBLOCK_TOKEN }}

      - name: Deploy to Vercel
        uses: amondnet/vercel-action@v25
        with:
          vercel-token:      \${{ secrets.VERCEL_TOKEN }}
          vercel-org-id:     \${{ secrets.VERCEL_ORG_ID }}
          vercel-project-id: \${{ secrets.VERCEL_PROJECT_ID_NUXT }}
          working-directory: examples/nuxt
          vercel-args: '--prod'
YAML;
    }

    /**
     * @param array<string, mixed> $openApiDocument
     * @return array<string, string>
     */
    public function generateNuxtExampleApp(array $openApiDocument): array
    {
        $version = (string) ($openApiDocument['info']['version'] ?? '1.1.0');
        $siteUrl = function_exists('home_url') ? rtrim((string) home_url('/'), '/') : 'https://cms.example.com';

        return [
            'package.json' => json_encode([
                'name'    => 'typeblock-nuxt-example',
                'version' => '1.1.0',
                'private' => true,
                'scripts' => ['dev' => 'nuxt dev', 'build' => 'nuxt build', 'generate' => 'nuxt generate'],
                'dependencies' => [
                    '@typeblock/nuxt' => '^' . $version,
                    '@typeblock/sdk'  => '^' . $version,
                    'nuxt'            => '^3.13.0',
                ],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",

            '.env.example' => <<<ENV
NUXT_PUBLIC_TYPEBLOCK_API_URL={$siteUrl}
NUXT_PUBLIC_TYPEBLOCK_TOKEN=your-bearer-token-here
ENV,

            'nuxt.config.ts' => <<<TS
export default defineNuxtConfig({
  modules: ['@typeblock/nuxt'],

  typeblock: {
    apiUrl: process.env.NUXT_PUBLIC_TYPEBLOCK_API_URL ?? '{$siteUrl}',
    token:  process.env.NUXT_PUBLIC_TYPEBLOCK_TOKEN  ?? '',
  },

  runtimeConfig: {
    public: {
      typeblockApiUrl: process.env.NUXT_PUBLIC_TYPEBLOCK_API_URL ?? '{$siteUrl}',
    },
  },
});
TS,

            'pages/index.vue' => <<<'VUE'
<script setup lang="ts">
const { data: site }  = useSite();
const { data: posts } = usePosts({ per_page: 6 });
</script>

<template>
  <main>
    <h1>{{ site?.meta?.name }}</h1>
    <p>{{ site?.meta?.description }}</p>
    <ul>
      <li v-for="post in posts?.data ?? []" :key="post.id">
        <NuxtLink :to="`/posts/${post.slug}`">{{ post.title }}</NuxtLink>
      </li>
    </ul>
  </main>
</template>
VUE,

            'pages/posts/[slug].vue' => <<<'VUE'
<script setup lang="ts">
const route   = useRoute();
const { data } = usePosts({ slug: route.params.slug as string, per_page: 1 });
const post    = computed(() => data.value?.data?.[0] ?? null);

useHead(() => ({
  title: post.value?.seo?.title ?? post.value?.title ?? '',
  meta:  [{ name: 'description', content: post.value?.seo?.description ?? '' }],
}));
</script>

<template>
  <main v-if="post">
    <h1>{{ post.title }}</h1>
    <p>{{ post.excerpt }}</p>
  </main>
  <main v-else><p>Post not found.</p></main>
</template>
VUE,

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
        $version = (string) ($openApiDocument['info']['version'] ?? '1.1.0');

        return <<<YAML
name: Publish @typeblock/astro + Deploy Example App

on:
  push:
    tags:
      - 'sdk-v*'
  workflow_dispatch:

jobs:
  publish-sdk:
    name: Build & publish @typeblock/astro
    runs-on: ubuntu-latest
    permissions:
      contents: read
      id-token: write

    steps:
      - uses: actions/checkout@v4

      - uses: actions/setup-node@v4
        with:
          node-version: '20'
          registry-url: 'https://registry.npmjs.org'

      - run: npm ci
      - run: npm run build

      - run: npm publish --provenance --access public
        env:
          NODE_AUTH_TOKEN: \${{ secrets.NPM_TOKEN }}

  deploy-example:
    name: Deploy Astro example app
    runs-on: ubuntu-latest
    needs: publish-sdk

    steps:
      - uses: actions/checkout@v4
      - uses: actions/setup-node@v4
        with:
          node-version: '20'

      - run: npm ci
        working-directory: examples/astro

      - run: npm run build
        working-directory: examples/astro
        env:
          TYPEBLOCK_API_URL: \${{ secrets.TYPEBLOCK_API_URL }}
          TYPEBLOCK_TOKEN:   \${{ secrets.TYPEBLOCK_TOKEN }}

      - name: Deploy to Vercel
        uses: amondnet/vercel-action@v25
        with:
          vercel-token:      \${{ secrets.VERCEL_TOKEN }}
          vercel-org-id:     \${{ secrets.VERCEL_ORG_ID }}
          vercel-project-id: \${{ secrets.VERCEL_PROJECT_ID_ASTRO }}
          working-directory: examples/astro
          vercel-args: '--prod'
YAML;
    }

    /**
     * @param array<string, mixed> $openApiDocument
     * @return array<string, string>
     */
    public function generateAstroExampleApp(array $openApiDocument): array
    {
        $version = (string) ($openApiDocument['info']['version'] ?? '1.1.0');
        $siteUrl = function_exists('home_url') ? rtrim((string) home_url('/'), '/') : 'https://cms.example.com';

        return [
            'package.json' => json_encode([
                'name'    => 'typeblock-astro-example',
                'version' => '1.1.0',
                'private' => true,
                'type'    => 'module',
                'scripts' => ['dev' => 'astro dev', 'build' => 'astro build', 'preview' => 'astro preview'],
                'dependencies' => [
                    '@typeblock/astro' => '^' . $version,
                    '@typeblock/sdk'   => '^' . $version,
                    'astro'            => '^5.0.0',
                ],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",

            '.env.example' => <<<ENV
TYPEBLOCK_API_URL={$siteUrl}
TYPEBLOCK_TOKEN=your-bearer-token-here
ENV,

            'astro.config.mjs' => <<<JS
import { defineConfig } from 'astro/config';
import typeblock from '@typeblock/astro';

export default defineConfig({
  integrations: [
    typeblock({
      apiUrl: import.meta.env.TYPEBLOCK_API_URL ?? '{$siteUrl}',
      token:  import.meta.env.TYPEBLOCK_TOKEN  ?? '',
    }),
  ],
  output: 'static',
});
JS,

            'src/content/config.ts' => <<<'TS'
import { defineCollection, z } from 'astro:content';
import { typeblockLoader } from '@typeblock/astro';

export const collections = {
  posts: defineCollection({
    loader: typeblockLoader({ contentType: 'posts', perPage: 100 }),
    schema: z.object({
      id:      z.number(),
      slug:    z.string(),
      title:   z.string(),
      excerpt: z.string().optional(),
    }).passthrough(),
  }),
};
TS,

            'src/pages/index.astro' => <<<'ASTRO'
---
import { getCollection } from 'astro:content';
const posts = await getCollection('posts');
---
<html lang="en">
  <head><meta charset="utf-8" /><title>TypeBlock + Astro</title></head>
  <body>
    <h1>TypeBlock + Astro</h1>
    <ul>
      {posts.map(post => (
        <li><a href={`/posts/${post.data.slug}`}>{post.data.title}</a></li>
      ))}
    </ul>
  </body>
</html>
ASTRO,

            'src/pages/posts/[slug].astro' => <<<'ASTRO'
---
import { getCollection, getEntry } from 'astro:content';

export async function getStaticPaths() {
  const posts = await getCollection('posts');
  return posts.map(post => ({ params: { slug: post.data.slug } }));
}

const { slug } = Astro.params;
const posts = await getCollection('posts', p => p.data.slug === slug);
const post  = posts[0]?.data;
---
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <title>{post?.title ?? 'Not found'}</title>
  </head>
  <body>
    {post ? (
      <main>
        <h1>{post.title}</h1>
        <p>{post.excerpt}</p>
      </main>
    ) : (
      <main><h1>Post not found</h1></main>
    )}
  </body>
</html>
ASTRO,

            'README.md' => $this->generateExampleReadme('Astro', $siteUrl, $version),
        ];
    }

    // -----------------------------------------------------------------------
    // Shared helpers
    // -----------------------------------------------------------------------

    private function generateExampleReadme(string $framework, string $siteUrl, string $version): string
    {
        $frameworkLower = strtolower($framework);

        return <<<MARKDOWN
# TypeBlock + {$framework} Example App

A complete, production-ready {$framework} example app powered by the TypeBlock headless WordPress API.

**TypeBlock API version:** `{$version}`  
**CMS endpoint:** `{$siteUrl}`

## Quick start

```bash
cp .env.example .env.local    # or .env for Nuxt/Astro
# Fill in TYPEBLOCK_API_URL and TYPEBLOCK_TOKEN
npm install
npm run dev
```

## Environment variables

| Variable | Description |
|---|---|
| `TYPEBLOCK_API_URL` | Your WordPress site URL |
| `TYPEBLOCK_TOKEN` | TypeBlock bearer token |

## Re-generate the SDK

```bash
# From your WordPress install
wp typeblock sdk export --output=./src/lib/typeblock-sdk.ts
wp typeblock sdk export --format={$frameworkLower} --output=./src/lib/typeblock-integration.ts
```

## Deploy

This example is pre-configured for Vercel. Set the environment variables in your project
settings and run `vercel --prod`.

## Learn more

- [TypeBlock documentation](https://typeblock.dev/docs)
- [TypeBlock API reference](https://typeblock.dev/docs/api)
MARKDOWN;
    }
}
