import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

// The frontend (CSS/JS) lives here; Laravel (backend/) serves the compiled files from backend/public/build.
export default defineConfig({
  plugins: [
    laravel({
      input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/admin.css', 'resources/js/admin.js'],
      publicDirectory: '../backend/public',
      hotFile: '../backend/public/hot',
      refresh: ['../backend/resources/views/**'],
    }),
  ],
  build: { emptyOutDir: true },
});
