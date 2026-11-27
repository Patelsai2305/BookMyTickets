export function mergeMovieCollections(collections) {
    const merged = new Map();

    for (const records of collections) {
        for (const record of records) {
            const id = String(record?.id ?? '').trim();
            if (!id) {
                throw new TypeError('Every movie record must have an ID.');
            }

            merged.set(id, {
                ...(merged.get(id) || {}),
                ...record,
                id
            });
        }
    }

    return merged;
}
