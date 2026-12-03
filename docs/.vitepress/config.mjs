import { defineConfig } from 'vitepress';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';
import { existsSync, statSync, readFileSync } from 'node:fs';

// Get the docs source root
const docsRoot = resolve(dirname(fileURLToPath(import.meta.url)), '..');

// The subpath these docs are published under
const base = '/project-monitor/';

// Make the dev server handle URLs the same way the live site does
// A directory URL missing its trailing slash gets a 301, a flat page is left alone
const trailingSlashRedirect = {
  name: 'project-monitor-docs-trailing-slash',
  apply: 'serve',
  configureServer(server) {
    server.middlewares.use((req, res, next) => {
      // Get the requested path and query string
      const [path, query = ''] = (req.url || '/').split('?');

      // If the path has an extension or already ends in a slash, hand off
      if (path.endsWith('/') || /\.[^/]+$/.test(path)) {
        return next();
      }

      // If the path is outside the docs, hand off
      if (!path.startsWith(base)) {
        return next();
      }

      // Get the path relative to the docs root
      const rel = path.slice(base.length);

      // If nothing is left, hand off
      if (!rel) {
        return next();
      }

      // If a flat page exists, serve it without redirecting
      if (existsSync(resolve(docsRoot, `${rel}.md`))) {
        return next();
      }

      // Get the directory which matches the path
      const dir = resolve(docsRoot, rel);

      // If that directory holds an index page
      if (existsSync(dir) && statSync(dir).isDirectory() && existsSync(resolve(dir, 'index.md'))) {
        // Redirect to the trailing-slash form
        res.statusCode = 301;
        res.setHeader('Location', `${path}/${query ? `?${query}` : ''}`);
        res.end();
        return;
      }

      // Otherwise hand off and let VitePress render its 404
      return next();
    });
  },
};

// Fallback values for the social sharing tags
const metaUrl = 'https://plugins.doublesecretagency.com/project-monitor/';
const metaTitle = 'Project Monitor plugin for Craft CMS';
const metaDescription = 'Keep an eye on the health of your Craft projects.';

// Default share image, none exists yet
// Set to a PNG path (ie: '/images/meta/project-monitor.png') once one has been made
const metaImage = null;

// Image formats which social platforms will render on a share card
const rasterFormats = ['.png', '.jpg', '.jpeg', '.gif', '.webp'];

// Remember each image's dimensions after measuring it once
const imageSizes = new Map();

// Get the full URL of a docs path
// Never build this with new URL(), a leading slash would drop the docs subpath
const absoluteUrl = (path) => {
  // If the path is already a full URL, use it as-is
  if (/^https?:\/\//.test(path)) {
    return path;
  }

  // Join the path to the docs root
  return metaUrl + path.replace(/^\//, '');
};

// Get the pixel dimensions of a docs image
const imageSize = (src) => {
  // If the image was already measured, use the stored dimensions
  if (imageSizes.has(src)) {
    return imageSizes.get(src);
  }

  // Get the file which the image points to
  const file = resolve(docsRoot, 'public', src.replace(/^\//, ''));

  // Initialize the dimensions
  let size = null;

  // If the file is a PNG, read its width and height out of the header
  if (src.toLowerCase().endsWith('.png') && existsSync(file)) {
    const header = readFileSync(file).subarray(16, 24);
    size = {width: header.readUInt32BE(0), height: header.readUInt32BE(4)};
  }

  // Store the dimensions
  imageSizes.set(src, size);

  // Return the dimensions
  return size;
};

// Get the image which best represents a page
// A page overrides the choice by naming an `image` in its frontmatter
const primaryImage = (pageData) => {
  // If the page names its own image, use it
  if (pageData.frontmatter.image) {
    return pageData.frontmatter.image;
  }

  // Get the page's source file
  const file = resolve(docsRoot, pageData.filePath);

  // If there is no source file, use the site default
  if (!existsSync(file)) {
    return metaImage;
  }

  // Get the page body, dropping the frontmatter so its values can't be read as images
  const body = readFileSync(file, 'utf-8').replace(/^---\r?\n[\s\S]*?\r?\n---/, '');

  // Loop through every image on the page
  for (const match of body.matchAll(/<img[^>]+src="([^"]+)"|!\[[^\]]*\]\(([^)]+)\)/g)) {
    const src = (match[1] || match[2]);

    // If the format won't render on a card, skip
    if (!rasterFormats.some((format) => src.toLowerCase().endsWith(format))) {
      continue;
    }

    // Return the first image which qualifies
    return src;
  }

  // Otherwise use the site default
  return metaImage;
};

// https://vitepress.dev/reference/site-config
export default defineConfig({

  title: "Project Monitor plugin",
  description: "Keep an eye on the health of your Craft projects.",

  // Give each page its own social sharing tags
  // Override the image on any page with an `image` frontmatter value
  transformPageData(pageData) {
    // Get the page's frontmatter
    const frontmatter = pageData.frontmatter;

    // Get the page's clean URL path
    // An index page keeps its trailing slash, matching the live site
    const path = pageData.relativePath
      .replace(/index\.md$/, '')
      .replace(/\.md$/, '');

    // Get the page's full URL
    const url = absoluteUrl(path);

    // Get the page title, or the site title on the home page
    const title = (pageData.title ? `${pageData.title} | ${metaTitle}` : metaTitle);

    // Get the page description, or the site description
    const description = (frontmatter.description || metaDescription);

    // Get the page's own share image, or the site default
    const image = primaryImage(pageData);

    // Initialize the image tags
    const imageTags = [];

    // If there is a share image, tag it
    if (image) {
      // Get the share image's full URL
      const imageUrl = absoluteUrl(image);

      // Get the share image's dimensions
      const size = imageSize(image);

      // Tag the image
      imageTags.push(
        ['meta', {property: 'og:image', content: imageUrl}],
        ['meta', {name: 'twitter:image', content: imageUrl}],
      );

      // If the dimensions are known, tag them so platforms can lay out the card early
      if (size) {
        imageTags.push(
          ['meta', {property: 'og:image:width', content: String(size.width)}],
          ['meta', {property: 'og:image:height', content: String(size.height)}],
        );
      }
    }

    // Initialize the page's head tags
    frontmatter.head ??= [];

    // Append the Open Graph and Twitter tags
    frontmatter.head.push(
      ['meta', {property: 'og:type', content: 'website'}],
      ['meta', {property: 'og:url', content: url}],
      ['meta', {property: 'og:title', content: title}],
      ['meta', {property: 'og:description', content: description}],
      ['meta', {name: 'twitter:card', content: (image ? 'summary_large_image' : 'summary')}],
      ['meta', {name: 'twitter:url', content: url}],
      ['meta', {name: 'twitter:title', content: title}],
      ['meta', {name: 'twitter:description', content: description}],
      ...imageTags,
    );
  },

  base: '/project-monitor/',
  cleanUrls: true,
  srcExclude: ['**/_*.md', '_*.md'],

  vite: {
    plugins: [trailingSlashRedirect],
  },

  themeConfig: {

    logo: '/images/icon.svg',
    search: {provider: 'local'},

    // https://vitepress.dev/reference/default-theme-config
    nav: [

      {
        component: 'NestedNavMenu',
        props: {
          text: 'Getting Started',
          activeMatch: '/getting-started/',
          items: [
            {text: 'Overview',        link: '/getting-started/'},
            {divider: true},
            {text: 'Installation',    link: '/getting-started/installation'},
            {text: 'Monitored Sites', link: '/getting-started/monitored-sites'},
            {text: 'Settings',        link: '/getting-started/settings'},
          ],
        },
      },
      {
        component: 'NestedNavMenu',
        props: {
          text: 'Monitor',
          activeMatch: '/monitor/',
          items: [
            {text: 'Overview',        link: '/monitor/'},
            {divider: true},
            {text: 'Troubleshooting', link: '/monitor/troubleshooting'},
          ],
        },
      },
      {
        component: 'NestedNavMenu',
        props: {
          text: 'Projects',
          activeMatch: '/projects/',
          items: [
            {text: 'Overview',         link: '/projects/'},
            {divider: true},
            {text: 'User Permissions', link: '/projects/permissions'},
          ],
        },
      },
      {
        text: 'More',
        items: [
          {text: 'Security',      link: '/security'},
          {text: 'Report Format', link: '/report-format'},
        ]
      },
    ],

    sidebar: {

      // Getting Started
      '/getting-started/': [
        {
          text: 'Getting Started',
          items: [
            {text: 'Overview', link: '/getting-started/'},
          ]
        },
        {
          items: [
            {text: 'Installation',    link: '/getting-started/installation'},
            {text: 'Monitored Sites', link: '/getting-started/monitored-sites'},
            {text: 'Settings',        link: '/getting-started/settings'},
          ]
        },
      ],

      // Monitor
      '/monitor/': [
        {
          text: 'Monitor',
          items: [
            {text: 'Overview', link: '/monitor/'},
          ]
        },
        {
          items: [
            {text: 'Troubleshooting', link: '/monitor/troubleshooting'},
          ]
        },
      ],

      // Projects
      '/projects/': [
        {
          text: 'Projects',
          items: [
            {text: 'Overview', link: '/projects/'},
          ]
        },
        {
          items: [
            {text: 'User Permissions', link: '/projects/permissions'},
          ]
        },
      ],

      // More
      '/': [
        {
          text: 'More',
          items: [
            {text: 'Security',      link: '/security'},
            {text: 'Report Format', link: '/report-format'},
          ]
        }
      ]

    },

    // Hide the on-page anchor sidebar
    aside: false,

    socialLinks: [
      {
        icon: {
          svg: `
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512" aria-hidden="true">
    <title>Plugin Store</title>
    <!--! Font Awesome Pro 6.5.1 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license (Commercial License) Copyright 2023 Fonticons, Inc. -->
    <path d="M96 0C78.3 0 64 14.3 64 32v96h64V32c0-17.7-14.3-32-32-32zM288 0c-17.7 0-32 14.3-32 32v96h64V32c0-17.7-14.3-32-32-32zM32 160c-17.7 0-32 14.3-32 32s14.3 32 32 32v32c0 77.4 55 142 128 156.8V480c0 17.7 14.3 32 32 32s32-14.3 32-32V412.8C297 398 352 333.4 352 256V224c17.7 0 32-14.3 32-32s-14.3-32-32-32H32z"/>
</svg>`
        },
        link: 'https://plugins.craftcms.com/project-monitor',
        ariaLabel: 'Plugin Store'
      },
      {
        icon: 'github',
        link: 'https://github.com/doublesecretagency/craft-projectmonitor'
      }
    ],

    docFooter: {
      prev: false,
      next: false
    },

    footer: {
      copyright: 'Copyright © Double Secret Agency'
    },

  }
})
