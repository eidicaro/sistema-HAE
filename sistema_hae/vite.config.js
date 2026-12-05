import { defineConfig } from 'vite';

export default defineConfig({
    publicDir: false,
    build: {
        outDir: 'public/build',
        rollupOptions: { input: ['public/js/app.js', 'public/css/app.css'] },
    },
});
