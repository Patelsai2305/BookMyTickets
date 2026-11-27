<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Movies - Admin Dashboard</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=1.5">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <aside class="admin-sidebar">
        <h2 class="admin-brand"><i class="fa-solid fa-user-shield"></i> BMT Admin</h2>
        <nav>
            <ul class="admin-nav">
                <li><a href="index.php"><i class="fa-solid fa-gauge-high"></i> Dashboard</a></li>
                <li><a href="movies.php" class="active"><i class="fa-solid fa-film"></i> Movies</a></li>
                <li><a href="bookings.php"><i class="fa-solid fa-ticket"></i> Bookings</a></li>
                <li><a href="showtimes.php"><i class="fa-solid fa-film"></i> Showtimes</a></li>
                <li><a href="theatres.php"><i class="fa-solid fa-location-dot"></i> Theatres</a></li>
                <li><a href="users.php"><i class="fa-solid fa-users"></i> Users</a></li>
                <li><a href="sql-sync.php"><i class="fa-solid fa-database"></i> SQL Sync</a></li>
                <li><a href="../index.php"><i class="fa-solid fa-house"></i> View Website</a></li>
            </ul>
        </nav>
    </aside>

    <main class="admin-content">
        <div class="admin-header">
            <div>
                <h1><i class="fa-solid fa-film"></i> Manage Movies</h1>
                <p class="admin-subtitle">Add movies to Firebase and sync them automatically across the website and app</p>
            </div>
        </div>

        <div class="admin-card">
            <h2 id="movie-form-title" class="admin-card-title"><i class="fa-solid fa-plus"></i> Add New Movie</h2>
            <form id="movie-form" class="form-grid">
                <div class="form-group">
                    <label for="movie-title">Movie Title</label>
                    <input id="movie-title" type="text" class="form-input" placeholder="The Batman" required>
                </div>
                <div class="form-group">
                    <label for="movie-status">Status</label>
                    <select id="movie-status" class="form-input" required>
                        <option value="Now Showing">Now Showing</option>
                        <option value="Upcoming">Upcoming</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="movie-release-date">Release Date</label>
                    <input id="movie-release-date" type="date" class="form-input" required>
                </div>
                <div class="form-group">
                    <label for="movie-category">Category</label>
                    <input id="movie-category" type="text" class="form-input" placeholder="Action, Drama, Thriller">
                </div>
                <div class="form-group">
                    <label for="movie-runtime">Runtime (Minutes)</label>
                    <input id="movie-runtime" type="number" min="0" class="form-input" placeholder="120">
                </div>
                <div class="form-group">
                    <label for="movie-rating">Rating</label>
                    <input id="movie-rating" type="number" min="0" max="10" step="0.1" class="form-input" placeholder="8.4">
                </div>
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label for="movie-description">Description</label>
                    <textarea id="movie-description" class="form-input" rows="4" placeholder="Short description or overview of the movie..."></textarea>
                </div>
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label for="movie-poster-upload">Poster Image Upload</label>
                    <input id="movie-poster-upload" type="file" accept="image/*" class="form-input">
                </div>
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label for="movie-poster">Poster URL / Base64</label>
                    <input id="movie-poster" type="text" class="form-input" placeholder="Paste a URL or raw image string /9j/...; upload fills this automatically">
                </div>
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label for="movie-banner-upload">Banner Image Upload</label>
                    <input id="movie-banner-upload" type="file" accept="image/*" class="form-input">
                </div>
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label for="movie-banner">Banner / Image URL String</label>
                    <input id="movie-banner" type="text" class="form-input" placeholder="Paste the raw image string or banner URL here /9j/...; upload fills this automatically">
                </div>
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label for="movie-backdrop-upload">Backdrop Image Upload</label>
                    <input id="movie-backdrop-upload" type="file" accept="image/*" class="form-input">
                </div>
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label for="movie-backdrop">Backdrop URL / Base64</label>
                    <input id="movie-backdrop" type="text" class="form-input" placeholder="Paste a URL or raw image string; upload fills this automatically">
                </div>
                <div class="form-group" style="grid-column: 1 / -1; display: flex; gap: 0.75rem;">
                    <button id="movie-submit" type="submit" class="btn btn-primary" style="flex: 1;">
                        <i class="fa-solid fa-cloud-arrow-up"></i> Add Movie to Firebase
                    </button>
                    <button id="cancel-edit" type="button" class="btn btn-outline" style="display: none;">
                        Cancel Edit
                    </button>
                </div>
            </form>
            <p id="form-status" class="form-status"></p>
        </div>

        <h2 class="section-heading"><i class="fa-solid fa-list"></i> Firebase Movies</h2>
        <div class="data-table-container">
            <table class="data-table" style="min-width: 1100px;">
                <thead>
                    <tr>
                        <th>Poster</th>
                        <th>Title</th>
                        <th>Status</th>
                        <th>Release</th>
                        <th>Category</th>
                        <th>Source</th>
                        <th>Edited By</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="movies-body">
                    <tr><td colspan="8"><div class="loading-cell">Loading movies...</div></td></tr>
                </tbody>
            </table>
        </div>
    </main>

    <script type="module">
        import { auth, db, doc, getDoc, getDocs, collection, onAuthStateChanged, serverTimestamp, writeBatch } from '../assets/js/firebase-config.js?v=3';
        import { mergeMovieCollections } from '../assets/js/movie-admin-utils.js';

        const tbody = document.getElementById('movies-body');
        const formStatus = document.getElementById('form-status');
        const movieForm = document.getElementById('movie-form');
        const formTitle = document.getElementById('movie-form-title');
        const submitButton = document.getElementById('movie-submit');
        const cancelEditButton = document.getElementById('cancel-edit');
        const releaseDateInput = document.getElementById('movie-release-date');
        const moviesById = new Map();
        let movieDataReady = false;
        let editingMovie = null;
        submitButton.disabled = true;

        function setFormStatus(message, isError = false) {
            formStatus.style.color = isError ? '#e50914' : '#10b981';
            formStatus.innerText = message;
        }

        function slugify(value) {
            return String(value || '')
                .toLowerCase()
                .trim()
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '') || `movie-${Date.now()}`;
        }

        function fileToBase64Payload(file) {
            return new Promise((resolve, reject) => {
                if (!file) {
                    reject(new Error('No file selected.'));
                    return;
                }

                const reader = new FileReader();
                reader.onload = () => {
                    const result = String(reader.result || '');
                    const cleaned = result.includes(',') ? result.split(',')[1] : result;
                    resolve(cleaned || '');
                };
                reader.onerror = () => reject(new Error('Could not read the selected image file.'));
                reader.readAsDataURL(file);
            });
        }

        async function handleImageUpload(event, targetFieldId) {
            const file = event.target.files && event.target.files[0];
            if (!file) return;

            try {
                const payload = await fileToBase64Payload(file);
                const field = document.getElementById(targetFieldId);
                if (field) field.value = payload;
                formStatus.style.color = '#10b981';
                formStatus.innerText = `✓ ${file.name} converted to Base64 and filled automatically.`;
            } catch (error) {
                formStatus.style.color = '#e50914';
                formStatus.innerText = 'Image upload failed: ' + error.message;
            }
        }

        document.getElementById('movie-poster-upload').addEventListener('change', (event) => handleImageUpload(event, 'movie-poster'));
        document.getElementById('movie-banner-upload').addEventListener('change', (event) => handleImageUpload(event, 'movie-banner'));
        document.getElementById('movie-backdrop-upload').addEventListener('change', (event) => handleImageUpload(event, 'movie-backdrop'));

        function normalizeMovieDocument(data = {}) {
            const title = data.title || data.name || 'Untitled Movie';
            const status = data.status || 'Now Showing';
            const releaseDate = data.release_date || data.releaseDate || '';
            const posterUrl = data.posterUrl || data.posterURL || data.poster_path || data.posterPath || data.poster || '';
            const backdropUrl = data.backdropUrl || data.backdropURL || data.backdrop_path || data.backdropPath || data.backdrop || '';
            const description = data.description || data.overview || '';
            const category = data.category || data.type || 'General';
            const bannerUrl = data.bannerUrl || data.bannerURL || data.banner_url || data.banner || data.image || data.imageUrl || data.image_url || data.poster || '';
            const source = data.source || data.editedBy || data.updatedBy || data.createdBy || data.editor || 'Web';
            const editedBy = data.editedBy || data.updatedBy || data.createdBy || data.editor || data.adminName || data.nameBy || 'Admin';

            return {
                id: String(data.id || slugify(title)),
                title,
                name: title,
                status,
                category,
                type: category,
                upcoming: status === 'Upcoming',
                description,
                overview: description,
                release_date: releaseDate,
                releaseDate,
                posterUrl,
                poster_path: posterUrl,
                posterPath: posterUrl,
                bannerUrl,
                bannerURL: bannerUrl,
                banner_url: bannerUrl,
                banner: bannerUrl,
                image: bannerUrl,
                imageUrl: bannerUrl,
                image_url: bannerUrl,
                backdropUrl,
                backdrop_path: backdropUrl,
                backdropPath: backdropUrl,
                vote_average: Number(data.vote_average ?? data.voteAverage ?? 0),
                voteAverage: Number(data.vote_average ?? data.voteAverage ?? 0),
                runtime: Number(data.runtime ?? 0),
                tmdbId: data.tmdbId || data.movieId || '',
                source,
                editedBy,
                active: data.active !== false,
                updatedAt: serverTimestamp()
            };
        }

        async function refreshMoviesFromFirebase() {
            movieDataReady = false;
            const [moviesResult, appMoviesResult] = await Promise.allSettled([
                getDocs(collection(db, 'Movies')),
                getDocs(collection(db, 'movies'))
            ]);

            const results = [
                { name: 'Movies', result: moviesResult },
                { name: 'movies', result: appMoviesResult }
            ];
            const failures = results
                .filter(({ result }) => result.status === 'rejected')
                .map(({ name, result }) => `${name}: ${result.reason?.message || result.reason}`);

            if (failures.length === results.length) {
                throw new Error(`Could not load movie records. ${failures.join(' | ')}`);
            }

            const collections = results.map(({ result }) => {
                if (result.status !== 'fulfilled') return [];

                return result.value.docs.map((docSnap) => {
                    try {
                        return normalizeMovieDocument({ ...docSnap.data(), id: docSnap.id });
                    } catch (error) {
                        console.error(`Could not read movie ${docSnap.ref.path}:`, error);
                        failures.push(`${docSnap.ref.path}: ${error.message}`);
                        return null;
                    }
                }).filter(Boolean);
            });

            moviesById.clear();
            for (const [id, movie] of mergeMovieCollections(collections)) {
                moviesById.set(id, movie);
            }

            movieDataReady = failures.length === 0;
            submitButton.disabled = !movieDataReady;
            renderMovies();
            return failures;
        }

        function renderMovies() {
            tbody.replaceChildren();
            const movies = [...moviesById.values()].sort((a, b) => String(a.title).localeCompare(String(b.title)));

            if (!movies.length) {
                tbody.innerHTML = '<tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-film"></i><p>No movies added yet.</p></div></td></tr>';
                return;
            }

            for (const movie of movies) {
                const row = document.createElement('tr');
                const posterCell = document.createElement('td');
                const poster = document.createElement('img');
                poster.src = movie.posterUrl || movie.poster_path || movie.posterPath || '../assets/img/no-poster.png';
                poster.alt = `${movie.title || 'Movie'} poster`;
                poster.style.cssText = 'width:54px;height:72px;object-fit:cover;border-radius:8px;border:1px solid rgba(255,255,255,0.15);';
                posterCell.appendChild(poster);
                row.appendChild(posterCell);

                const titleCell = document.createElement('td');
                const title = document.createElement('strong');
                title.textContent = movie.title || 'Untitled Movie';
                titleCell.appendChild(title);
                row.appendChild(titleCell);

                const statusCell = document.createElement('td');
                const status = document.createElement('span');
                status.className = `badge ${movie.status === 'Upcoming' ? 'badge-warning' : 'badge-success'}`;
                status.textContent = movie.status || 'Now Showing';
                statusCell.appendChild(status);
                row.appendChild(statusCell);

                for (const value of [
                    movie.release_date || movie.releaseDate || '—',
                    movie.category || '—',
                    movie.source || movie.editedBy || 'Web',
                    movie.editedBy || movie.updatedBy || movie.createdBy || movie.editor || 'Admin'
                ]) {
                    const cell = document.createElement('td');
                    cell.textContent = String(value);
                    row.appendChild(cell);
                }

                const actions = document.createElement('td');
                const editButton = document.createElement('button');
                editButton.type = 'button';
                editButton.className = 'btn btn-outline btn-sm me-2';
                editButton.dataset.action = 'edit';
                editButton.dataset.id = movie.id;
                editButton.textContent = 'Edit';

                const deleteButton = document.createElement('button');
                deleteButton.type = 'button';
                deleteButton.className = 'btn btn-danger btn-sm';
                deleteButton.dataset.action = 'delete';
                deleteButton.dataset.id = movie.id;
                deleteButton.textContent = 'Delete';

                actions.append(editButton, deleteButton);
                row.appendChild(actions);
                tbody.appendChild(row);
            }
        }

        function beginEditing(movie) {
            editingMovie = {
                id: movie.id,
                releaseDate: String(movie.release_date || movie.releaseDate || '')
            };

            document.getElementById('movie-title').value = movie.title || '';
            document.getElementById('movie-status').value = movie.status || 'Now Showing';
            releaseDateInput.value = /^\d{4}-\d{2}-\d{2}$/.test(editingMovie.releaseDate)
                ? editingMovie.releaseDate
                : '';
            releaseDateInput.required = false;
            document.getElementById('movie-category').value = movie.category || '';
            document.getElementById('movie-runtime').value = movie.runtime || '';
            document.getElementById('movie-rating').value = movie.vote_average ?? movie.voteAverage ?? '';
            document.getElementById('movie-description').value = movie.description || movie.overview || '';
            document.getElementById('movie-poster').value = movie.posterUrl || movie.poster_path || movie.posterPath || '';
            document.getElementById('movie-banner').value = movie.bannerUrl || movie.bannerURL || movie.banner || '';
            document.getElementById('movie-backdrop').value = movie.backdropUrl || movie.backdrop_path || movie.backdropPath || '';
            formTitle.innerHTML = '<i class="fa-solid fa-pen-to-square"></i> Update Movie';
            submitButton.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Save Movie Changes';
            cancelEditButton.style.display = 'inline-flex';
            setFormStatus(`Editing "${movie.title}". Save changes when finished.`);
            document.getElementById('movie-title').focus();
        }

        function resetMovieForm() {
            movieForm.reset();
            editingMovie = null;
            releaseDateInput.required = true;
            document.getElementById('movie-status').value = 'Now Showing';
            formTitle.innerHTML = '<i class="fa-solid fa-plus"></i> Add New Movie';
            submitButton.innerHTML = '<i class="fa-solid fa-cloud-arrow-up"></i> Add Movie to Firebase';
            cancelEditButton.style.display = 'none';
            formStatus.innerText = '';
        }

        cancelEditButton.addEventListener('click', resetMovieForm);

        tbody.addEventListener('click', async (event) => {
            const button = event.target.closest('button[data-action]');
            if (!button || !tbody.contains(button)) return;

            const id = button.dataset.id;
            const movie = moviesById.get(id);
            if (!movie) return;

            if (!movieDataReady) {
                setFormStatus('Movie records are incomplete. Refresh and retry before changing movies.', true);
                return;
            }

            if (button.dataset.action === 'edit') {
                beginEditing(movie);
                return;
            }

            if (button.dataset.action !== 'delete' || !confirm(`Delete "${movie.title}" from Firebase?`)) return;
            button.disabled = true;

            try {
                const batch = writeBatch(db);
                batch.delete(doc(db, 'Movies', id));
                batch.delete(doc(db, 'movies', id));
                await batch.commit();

                if (editingMovie?.id === id) resetMovieForm();
            } catch (error) {
                button.disabled = false;
                setFormStatus(`Delete failed: ${error.message}`, true);
                return;
            }

            try {
                const failures = await refreshMoviesFromFirebase();
                setFormStatus(failures.length
                    ? `Movie deleted, but some records could not be refreshed: ${failures.join(' | ')}`
                    : 'Movie deleted from Firebase.');
            } catch (error) {
                button.disabled = false;
                setFormStatus(`Movie deleted, but the list could not be refreshed: ${error.message}`, true);
            }
        });

        async function saveMovie(payload, movieId = null) {
            const title = payload.title.trim();
            const existingMovie = movieId ? moviesById.get(movieId) : null;
            if (movieId && !existingMovie) {
                throw new Error('This movie is no longer in the list. Refresh and try again.');
            }

            const id = movieId || slugify(title);
            if (!movieId && moviesById.has(id)) {
                throw new Error('A movie with this title already exists. Use Edit in the movie list instead.');
            }

            const releaseDate = payload.releaseDate || existingMovie?.release_date || existingMovie?.releaseDate || '';
            if (!title || (!movieId && !releaseDate)) {
                throw new Error('Enter a movie title and release date.');
            }

            const status = payload.status || 'Now Showing';
            const movieData = normalizeMovieDocument({
                id,
                title,
                name: title,
                status,
                category: payload.category || 'General',
                type: payload.category || 'General',
                upcoming: status === 'Upcoming',
                description: payload.description || '',
                overview: payload.description || '',
                release_date: releaseDate,
                releaseDate,
                posterUrl: payload.poster || '',
                poster_path: payload.poster || '',
                posterPath: payload.poster || '',
                bannerUrl: payload.banner || payload.poster || '',
                bannerURL: payload.banner || payload.poster || '',
                banner_url: payload.banner || payload.poster || '',
                banner: payload.banner || payload.poster || '',
                image: payload.banner || payload.poster || '',
                imageUrl: payload.banner || payload.poster || '',
                image_url: payload.banner || payload.poster || '',
                backdropUrl: payload.backdrop || '',
                backdrop_path: payload.backdrop || '',
                backdropPath: payload.backdrop || '',
                vote_average: Number(payload.rating || 0),
                voteAverage: Number(payload.rating || 0),
                runtime: Number(payload.runtime || 0),
                tmdbId: existingMovie?.tmdbId || '',
                source: 'Web',
                editedBy: 'Admin',
                updatedBy: 'Admin',
                active: existingMovie?.active !== false
            });

            movieData.updatedBy = 'Admin';
            if (!movieId) {
                movieData.createdBy = 'Admin';
                movieData.addedAt = serverTimestamp();
            }

            const batch = writeBatch(db);
            for (const collectionName of ['Movies', 'movies']) {
                batch.set(
                    doc(db, collectionName, id),
                    movieData,
                    { merge: Boolean(movieId) }
                );
            }
            await batch.commit();
        }

        movieForm.onsubmit = async (event) => {
            event.preventDefault();

            if (!movieDataReady) {
                setFormStatus('Movie records are incomplete. Refresh and retry before changing movies.', true);
                return;
            }

            const payload = {
                title: document.getElementById('movie-title').value.trim(),
                status: document.getElementById('movie-status').value,
                releaseDate: releaseDateInput.value,
                category: document.getElementById('movie-category').value.trim(),
                runtime: document.getElementById('movie-runtime').value,
                rating: document.getElementById('movie-rating').value,
                description: document.getElementById('movie-description').value.trim(),
                poster: document.getElementById('movie-poster').value.trim(),
                banner: document.getElementById('movie-banner').value.trim(),
                backdrop: document.getElementById('movie-backdrop').value.trim()
            };

            if (!payload.title || (!editingMovie && !payload.releaseDate)) {
                setFormStatus('Please enter the movie title and release date.', true);
                return;
            }

            const editingId = editingMovie?.id || null;
            submitButton.disabled = true;
            try {
                await saveMovie(payload, editingId);
            } catch (error) {
                setFormStatus(`Save failed: ${error.message}`, true);
                submitButton.disabled = !movieDataReady;
                return;
            }

            resetMovieForm();
            try {
                const failures = await refreshMoviesFromFirebase();
                setFormStatus(failures.length
                    ? `${editingId ? 'Movie updated' : 'Movie added'}, but some records could not be refreshed: ${failures.join(' | ')}`
                    : `${editingId ? 'Movie updated' : 'Movie added'} in Firebase. The website and app will sync it automatically.`);
            } catch (error) {
                setFormStatus(`${editingId ? 'Movie updated' : 'Movie added'}, but the list could not be refreshed: ${error.message}`, true);
            } finally {
                submitButton.disabled = !movieDataReady;
            }
        };

        onAuthStateChanged(auth, async (user) => {
            if (!user) {
                window.location.href = '../login.php?redirect=' + encodeURIComponent(window.location.href);
                return;
            }

            try {
                const userDoc = await getDoc(doc(db, 'Users', user.uid));
                const userData = userDoc.exists() ? userDoc.data() : {};
                const isAdmin = userData.role === 'admin' || userData.isAdmin === true || userData.isAdmin === 'true';
                if (!userDoc.exists() || !isAdmin) {
                    window.location.href = '../index.php';
                    return;
                }

                const failures = await refreshMoviesFromFirebase();
                if (failures.length) {
                    setFormStatus(`Some movie records could not be loaded: ${failures.join(' | ')}`, true);
                }
            } catch (error) {
                console.error('Unable to load admin movie records:', error);
                tbody.replaceChildren();
                const row = document.createElement('tr');
                const cell = document.createElement('td');
                cell.colSpan = 8;
                cell.textContent = 'Unable to load movies. Check the Firebase connection and permissions, then refresh.';
                row.appendChild(cell);
                tbody.appendChild(row);
                setFormStatus(`Movie load failed: ${error.message}`, true);
            }
        });
    </script>
</body>
</html>
