<?php
class TMDB {
    private const CACHE_TTL_SECONDS = 600;
    private const MAX_STALE_SECONDS = 86400;

    private string $apiKey = '12711b61d7c6fd67d82d3624be601459';
    private string $baseUrl = 'https://api.themoviedb.org/3';
    private string $imageCdn = 'https://image.tmdb.org/t/p/w500';
    private string $backdropCdn = 'https://image.tmdb.org/t/p/original';

    public function getNowPlaying(): array {
        return $this->getNowStreaming();
    }

    public function getNowStreaming(): array {
        $today = date('Y-m-d');
        $windowStart = date('Y-m-d', strtotime('-180 days'));

        $results = $this->fetch('/discover/movie', [
            'sort_by' => 'primary_release_date.desc',
            'language' => 'en-US',
            'region' => 'IN',
            'include_adult' => 'false',
            'include_video' => 'false',
            'with_release_type' => '2|3',
            'primary_release_date.gte' => $windowStart,
            'primary_release_date.lte' => $today,
            'vote_count.gte' => 20,
            'page' => 1,
        ]);

        if (!empty($results['results'])) {
            return $results;
        }

        return $this->fetch('/movie/now_playing', ['language' => 'en-US', 'region' => 'IN']);
    }

    public function getUpcoming(): array {
        $today = date('Y-m-d');

        $results = $this->fetch('/discover/movie', [
            'sort_by' => 'primary_release_date.asc',
            'language' => 'en-US',
            'region' => 'IN',
            'include_adult' => 'false',
            'include_video' => 'false',
            'with_release_type' => '2|3',
            'primary_release_date.gte' => $today,
            'vote_count.gte' => 10,
            'page' => 1,
        ]);

        if (!empty($results['results'])) {
            return $results;
        }

        return $this->fetch('/movie/upcoming', ['language' => 'en-US', 'region' => 'IN']);
    }

    public function getMovieDetails(int|string $id): array {
        return $this->fetch('/movie/' . $id, ['append_to_response' => 'videos,credits']);
    }

    public function getMovieCredits(int|string $id): array {
        return $this->fetch('/movie/' . $id . '/credits');
    }

    public function getMovieVideos(int|string $id): array {
        return $this->fetch('/movie/' . $id . '/videos');
    }

    public function searchMovie(string $query): array {
        return $this->fetch('/search/movie', ['query' => $query]);
    }

    public function getGenres(): array {
        return $this->fetch('/genre/movie/list');
    }

    public function getMoviesByGenre(int|string $genreId): array {
        return $this->fetch('/discover/movie', ['with_genres' => $genreId]);
    }

    public function getImageUrl(?string $path, string $fallback = 'assets/img/no-poster.png'): string {
        if (empty($path)) return $fallback;
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, 'data:image/')) return $path;
        if (str_starts_with($path, '/')) return $this->imageCdn . $path;
        return 'data:image/jpeg;base64,' . $path;
    }

    public function getBackdropUrl(?string $path, string $fallback = ''): string {
        if (empty($path)) return $fallback;
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, 'data:image/')) return $path;
        if (str_starts_with($path, '/')) return $this->backdropCdn . $path;
        return 'data:image/jpeg;base64,' . $path;
    }

    private function fetch(string $endpoint, array $params = []): array {
        $cacheable = in_array($endpoint, [
            '/discover/movie',
            '/genre/movie/list',
            '/movie/now_playing',
            '/movie/upcoming',
        ], true);
        $cachePath = $cacheable
            ? sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bookmyticket-tmdb-' .
                hash('sha256', $endpoint . '?' . http_build_query($params)) . '.json'
            : null;
        $cachedResponse = $cachePath === null ? null : $this->readCachedResponse($cachePath);
        $cacheAge = $cachedResponse === null ? null : time() - $cachedResponse['saved_at'];
        if ($cacheAge !== null && $cacheAge >= 0 && $cacheAge < self::CACHE_TTL_SECONDS) {
            return $cachedResponse['data'];
        }

        $params['api_key'] = $this->apiKey;
        $url = $this->baseUrl . $endpoint . '?' . http_build_query($params);

        $lastError = null;
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
            curl_setopt($ch, CURLOPT_USERAGENT, 'BookMyTicket/1.0');
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

            if ($response === false) {
                $lastError = curl_error($ch);
                curl_close($ch);
                if ($attempt < 3) {
                    usleep(500000);
                    continue;
                }
                error_log('TMDB request failed: ' . $lastError);
                $staleResponse = $this->getStaleResponse($cachedResponse);
                if ($staleResponse !== null) {
                    return $staleResponse;
                }
                return ['results' => []];
            }

            curl_close($ch);

            $data = json_decode($response, true);
            if (is_array($data)) {
                if (($data['success'] ?? true) === true) {
                    if ($cachePath !== null) {
                        $this->writeCachedResponse($cachePath, $data);
                    }
                    return $data;
                }
                if ($attempt < 3) {
                    usleep(500000);
                    continue;
                }
            }

            if (is_array($data)) {
                return $data;
            }

            if ($attempt < 3) {
                usleep(500000);
                continue;
            }

            error_log('TMDB returned an invalid response for ' . $endpoint . '.');
            $staleResponse = $this->getStaleResponse($cachedResponse);
            if ($staleResponse !== null) {
                return $staleResponse;
            }
            return ['results' => []];
        }

        return ['results' => []];
    }

    private function readCachedResponse(string $cachePath): ?array {
        if (!is_file($cachePath)) {
            return null;
        }

        $contents = file_get_contents($cachePath);
        if (!is_string($contents)) {
            error_log('TMDB response cache could not be read.');
            return null;
        }

        $cache = json_decode($contents, true);
        if (
            !is_array($cache)
            || !is_int($cache['saved_at'] ?? null)
            || !is_array($cache['data'] ?? null)
        ) {
            return null;
        }

        return $cache;
    }

    private function writeCachedResponse(string $cachePath, array $data): void {
        $contents = json_encode([
            'saved_at' => time(),
            'data' => $data,
        ], JSON_UNESCAPED_SLASHES);
        if (!is_string($contents) || file_put_contents($cachePath, $contents, LOCK_EX) === false) {
            error_log('TMDB response cache could not be written.');
        }
    }

    private function getStaleResponse(?array $cachedResponse): ?array {
        if ($cachedResponse === null) {
            return null;
        }

        $age = time() - $cachedResponse['saved_at'];
        if ($age < 0 || $age > self::CACHE_TTL_SECONDS + self::MAX_STALE_SECONDS) {
            return null;
        }

        return $cachedResponse['data'];
    }
}
?>
