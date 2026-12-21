import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import { extname, resolve, sep } from 'node:path';
import { fileURLToPath } from 'node:url';

const projectRoot = resolve(fileURLToPath(new URL('../..', import.meta.url)));
const contentTypes = {
    '.css': 'text/css; charset=utf-8',
    '.html': 'text/html; charset=utf-8',
    '.js': 'text/javascript; charset=utf-8',
    '.mjs': 'text/javascript; charset=utf-8',
};

export function createLocalServer() {
    return createServer(async (request, response) => {
        const requestUrl = new URL(request.url || '/', 'http://127.0.0.1');
        const pathname = decodeURIComponent(requestUrl.pathname);
        const filePath = resolve(projectRoot, `.${pathname}`);

        if (filePath !== projectRoot && !filePath.startsWith(`${projectRoot}${sep}`)) {
            response.writeHead(403).end('Forbidden');
            return;
        }

        try {
            const contents = await readFile(filePath);
            response.writeHead(200, {
                'content-type': contentTypes[extname(filePath)] || 'application/octet-stream',
                'cache-control': 'no-store',
            });
            response.end(contents);
        } catch (error) {
            if (error?.code === 'ENOENT' || error?.code === 'EISDIR') {
                response.writeHead(404).end('Not found');
                return;
            }
            response.writeHead(500).end('Local test server error');
            console.error(error);
        }
    });
}

export async function listenLocalServer(port = 0) {
    const server = createLocalServer();
    await new Promise((resolveListen, reject) => {
        server.once('error', reject);
        server.listen(port, '127.0.0.1', resolveListen);
    });
    const address = server.address();
    if (!address || typeof address === 'string') {
        throw new Error('Local test server did not bind to a TCP port');
    }

    return {
        server,
        url: `http://127.0.0.1:${address.port}`,
    };
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const port = Number(process.env.PORT || 4173);
    const { url } = await listenLocalServer(port);
    console.log(`Local E2E fixture server listening at ${url}`);
}
