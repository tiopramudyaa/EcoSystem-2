/**
 * Tailwind v3 build for the main layout (resources/views/dashboard.blade.php).
 *
 * The layout used to load the Tailwind v3 Play CDN, which compiles CSS in the browser on every page. This config produces the
 * same CSS ahead of time with the very same engine (3.4.17), so pages look exactly as before but load a cached static file.
 * The rest of the app (login and other pages built with Vite) keeps using Tailwind v4 from resources/css/app.css.
 *
 * Rebuild with `npm run build:css-v3` (or `npm run build`) after adding classes to views, JS or PHP.
 */
module.exports = {
    content: [
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
        './public/js/**/*.js',
        './app/**/*.php',
    ],
    theme: {
        extend: {
            colors: {
                // The accent colour is per user; the layout publishes it as space-separated RGB channels.
                primary: 'rgb(var(--primary-rgb) / <alpha-value>)',
                'primary-dark': 'rgb(var(--primary-dark-rgb) / <alpha-value>)',
            },
        },
    },
    plugins: [],
};
