const {readdirSync} = require('node:fs');
const {join} = require('node:path');
const {spawnSync} = require('node:child_process');

process.chdir(join(__dirname, '..'));
function files(directory, extension) {
    return readdirSync(directory, {withFileTypes: true}).flatMap(entry => {
        const name = join(directory, entry.name);
        if (entry.isDirectory()) return entry.name === 'cache' ? [] : files(name, extension);
        return name.endsWith(extension) ? [name] : [];
    });
}
const checks = [
    ...files('js', '.js').map(file => [process.execPath, ['--check', file]]),
    ...files('scripts', '.cjs').map(file => [process.execPath, ['--check', file]]),
    [process.execPath, ['--check', 'vite.config.js']],
    ...['laravel/app', 'laravel/routes', 'laravel/config', 'laravel/bootstrap', 'laravel/public', 'laravel/tests', 'server']
        .flatMap(directory => files(directory, '.php')).map(file => ['php', ['-l', file]])
];
for (const [command, args] of checks) {
    const result = spawnSync(command, args, {stdio: 'inherit'});
    if (result.error) console.error(result.error.message);
    if (result.status !== 0) process.exit(result.status || 1);
}
console.log(`${checks.length} archivos: sintaxis correcta (no sustituye lint ni tipos).`);
