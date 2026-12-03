import { viteBundler } from '@vuepress/bundler-vite'
import { defaultTheme } from '@vuepress/theme-default'
import { defineUserConfig } from 'vuepress'
import { searchPlugin } from '@vuepress/plugin-search'
import { shikiPlugin } from '@vuepress/plugin-shiki'

const isProd = process.env.NODE_ENV === 'production'

export default defineUserConfig({
  bundler: viteBundler({
    viteOptions: {
      ssr: {
        noExternal: true,
      },
    },
  }),
  theme: defaultTheme({
    nav: [
      { text: 'Guide', link: '/' },
      { text: 'Overview', link: '/overview.html' },
      { text: 'Usage', link: '/usage.html' },
      { text: 'Advanced', link: '/advanced-usage.html' },
      { text: 'Reference', link: '/reference.html' },
      { text: 'Author', link: 'https://jakobosterberger.com' },
      { text: 'Blog', link: 'https://jakobosterberger.com/posts' }
    ],

    repo: 'jk-oster/laravel-cron-monitor',
    docsBranch: 'gh-pages',
    docsDir: './docs',
    editLink: true,
    editLinkText: 'Edit this page on GitHub',
    sidebarDepth: 2,
    sidebar: [
      { text: 'Getting started', link: '/' },
      { text: 'How it works', link: '/overview.html' },
      { text: 'Usage', link: '/usage.html' },
      { text: 'Advanced usage', link: '/advanced-usage.html' },
      { text: 'API reference', link: '/reference.html' },
    ],
    home: '/',
    colorMode: 'auto',

    themePlugins: {
      // only enable git plugin in production mode
      git: isProd,
      // use shiki plugin in production mode instead
      prismjs: !isProd,
    },
  }),

  lang: 'en-US',
  title: 'Cron Monitor for laravel',
  description: 'laravel package to monitor external cron jobs. Inspired by spatie uptime monitor',
  base: '/laravel-cron-monitor/',

  plugins: [
    searchPlugin(),

    // only enable shiki plugin in production mode
    isProd
      ? shikiPlugin({
          langs: ['bash', 'diff', 'json', 'md', 'ts', 'vue', 'php'],
          theme: 'dark-plus',
        })
      : [],
  ],

  // the pinned theme reads the page type from `type`; keep the home layout
  extendsPage(page) {
    if (page.path === '/' && page.frontmatter.home === true) {
      page.frontmatter.type = 'home'
    }
  },
});
