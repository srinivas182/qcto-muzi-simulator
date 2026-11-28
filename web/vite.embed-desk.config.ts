import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import { defineConfig } from 'vite';

// The app's offline desktop simulator: one IIFE script plus its CSS, inlined into dist/embed/sim-desk.html.
export default defineConfig({
  plugins: [react(), tailwindcss()],
  define: { 'process.env.NODE_ENV': '"production"' },
  build: {
    outDir: 'dist-embed-desk',
    emptyOutDir: true,
    target: 'es2020',
    cssCodeSplit: false,
    lib: { entry: 'src/embed/desk.tsx', name: 'SimuWorkDesk', formats: ['iife'], fileName: () => 'desk.js', cssFileName: 'desk' },
  },
});
