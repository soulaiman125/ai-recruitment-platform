export async function readImage(file: File) {
    if (
        !['image/png', 'image/jpeg', 'image/webp'].includes(file.type) ||
        file.size > 5 * 1024 * 1024
    ) {
        throw Error('Choose a PNG, JPG or WebP under 5 MB.');
    }

    const image = await createImageBitmap(file);
    const w = image.width,
        h = image.height;
    image.close();

    if (w * h > 16000000) {
        throw Error('Crop this image to under 16 megapixels.');
    }

    const { createWorker, OEM } = await import('tesseract.js');
    const root = location.origin + '/build/ocr';
    const worker = await createWorker('eng', OEM.LSTM_ONLY, {
        workerPath: root + '/worker.min.js',
        corePath: root + '/core.wasm.js',
        langPath: root,
        workerBlobURL: false,
    });

    try {
        const { data } = await worker.recognize(file);

        if (!data.text.trim()) {
            throw Error('No readable text. Try a clearer screenshot.');
        }

        return data.text.trim();
    } finally {
        await worker.terminate();
    }
}

export async function connectResources(address: string) {
    const url = new URL(address);

    if (
        !['localhost', '127.0.0.1', '[::1]'].includes(url.hostname) ||
        !['http:', 'https:'].includes(url.protocol) ||
        url.username ||
        url.password ||
        url.search ||
        url.hash
    ) {
        throw Error(
            'Use a local MCP server URL without credentials or a query string.',
        );
    }

    const [{ Client }, { StreamableHTTPClientTransport }] = await Promise.all([
        import('@modelcontextprotocol/sdk/client/index.js'),
        import('@modelcontextprotocol/sdk/client/streamableHttp.js'),
    ]);
    const client = new Client({ name: 'recruitai-reader', version: '1.0.0' });
    const transport = new StreamableHTTPClientTransport(url, {
        fetch: (input, init) => {
            const target = new URL(String(input));

            if (target.href !== url.href) {
                throw Error('Unexpected server URL.');
            }

            return fetch(input, {
                ...init,
                redirect: 'error',
                credentials: 'omit',
                referrerPolicy: 'no-referrer',
                signal: AbortSignal.timeout(15000),
            });
        },
    });

    try {
        await client.connect(transport);
        const { resources } = await client.listResources();

        return {
            resources: resources.slice(0, 50),
            close: () => client.close(),
            read: async (uri: string) => {
                if (!resources.some((r) => r.uri === uri)) {
                    throw Error('Unknown resource.');
                }

                const { contents } = await client.readResource({ uri });
                const text = contents
                    .map((part) => ('text' in part ? part.text : ''))
                    .join('\n')
                    .trim();

                if (!text) {
                    throw Error('This resource has no text.');
                }

                return text;
            },
        };
    } catch (e) {
        await client.close();

        throw e;
    }
}
