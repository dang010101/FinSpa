import { defineConfig } from 'vite';

// Chỉ dùng khi phát triển frontend. Khách chạy ngay tài sản đã build trong public/build.
export default defineConfig({
    publicDir: false,
    build: {
        outDir: 'public/build',
        emptyOutDir: true,
        manifest: 'manifest.json',
        rollupOptions: {
            input: ['resources/scss/app.scss', 'resources/js/app.js'],
        },
    },
});
