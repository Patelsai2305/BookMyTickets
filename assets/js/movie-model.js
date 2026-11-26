// Movie model mapping — keeps the Web app in sync with the Android app's
// Firestore documents, which may use either Android/TMDB or Web field names.
export function getMovieIndustry(movie = {}) {
    const raw = movie.raw && typeof movie.raw === 'object' ? movie.raw : movie;
    const explicitIndustry = [
        movie.industry, movie.movieIndustry, movie.movie_industry,
        raw.industry, raw.movieIndustry, raw.movie_industry
    ].find(value => value !== undefined && value !== null && String(value).trim() !== '');

    if (explicitIndustry !== undefined) {
        const normalizedIndustry = String(explicitIndustry).trim().toLowerCase();
        if (normalizedIndustry.includes('bollywood')) return 'bollywood';
        if (normalizedIndustry.includes('hollywood')) return 'hollywood';
    }

    const language = String(
        movie.original_language || movie.originalLanguage || movie.language
        || raw.original_language || raw.originalLanguage || raw.language || ''
    ).trim().toLowerCase();
    if (language === 'hi' || language === 'hindi') return 'bollywood';
    if (language === 'en' || language === 'english') return 'hollywood';
    return 'other';
}

export function normalizeMovie(id, data = {}) {
    const raw = data || {};
    const posterCandidates = [
        raw.posterUrl, raw.posterURL, raw.poster_url,
        raw.posterPath, raw.poster_path, raw.poster,
        raw.bannerUrl, raw.bannerURL, raw.banner_url,
        raw.banner, raw.image, raw.imageUrl, raw.image_url,
        raw.moviePoster, raw.posterImage, raw.poster_image,
        raw.cover, raw.coverImage, raw.cover_url
    ];
    const backdropCandidates = [
        raw.backdropUrl, raw.backdropURL, raw.backdrop_url,
        raw.backdropPath, raw.backdrop_path, raw.backdrop,
        raw.bannerUrl, raw.bannerURL, raw.banner_url,
        raw.banner, raw.backdropImage, raw.backdrop_image
    ];

    const source = raw.source || raw.editedBy || raw.updatedBy || raw.createdBy || raw.editor || raw.author || 'Unknown';
    const editedBy = raw.editedBy || raw.updatedBy || raw.createdBy || raw.editor || raw.author || raw.adminName || raw.nameBy || 'Unknown';

    return {
        id,
        // title (Android/TMDB) vs name (Web fallback)
        title: raw.title || raw.name || 'Untitled',
        // posterUrl (Android) vs posterPath / poster_path (TMDB) vs poster (Web)
        poster: posterCandidates.find(value => value !== undefined && value !== null && value !== '') || '',
        backdrop: backdropCandidates.find(value => value !== undefined && value !== null && value !== '') || '',
        // status ("Now Playing") vs category ("now_playing")
        status: raw.status || '',
        category: raw.category || raw.type || '',
        industry: getMovieIndustry(raw),
        upcoming: raw.upcoming === true,
        tmdbId: raw.tmdbId || raw.movieId || raw.id || id,
        source,
        editedBy,
        raw
    };
}

// True when the movie should be listed under "Upcoming" rather than "Now Playing".
export function isUpcomingMovie(movie) {
    return movie.upcoming
        || movie.category.toLowerCase().includes('upcoming')
        || movie.status.toLowerCase().includes('upcoming');
}
