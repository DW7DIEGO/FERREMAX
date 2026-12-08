export default {
    server: {
        proxy: { '/api': 'http://127.0.0.1:8080' },
        fs: { deny: ['**/.env', '**/.env.*', '**/*.db', '**/*.sqlite', '**/*.db-*', '**/server/**', '**/laravel/**', '**/database/**'] }
    }
};
