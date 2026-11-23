// ============================================================
// 1️⃣ الإعدادات والمفاتيح (Configuration) 🔑
// ============================================================
const API_KEY         = "69a5732e7325f05ad1e04c5d44edc1c1";
const BASE_URL        = "https://api.themoviedb.org/3";
const IMAGE_URL       = "https://image.tmdb.org/t/p/w1280";
const CAST_IMAGE_URL  = "https://image.tmdb.org/t/p/w300";
const PLACEHOLDER_IMG = "https://placehold.co/300x450/111111/ffffff?text=All+In+One";

// ============================================================
// 2️⃣ كود البحث والصفحات الرئيسية (Search & Main Grid) 🔍
// ============================================================
const searchInput  = document.getElementById('search-input');
const searchBtn    = document.getElementById('search-btn');
const dbSearchForm = document.getElementById('db-search-form');
const mainGrid     = document.getElementById('main-grid');

// تفعيل البحث الفوري لـ TMDB فقط في الصفحات التي لا تحتوي على فورم بحث قاعدة البيانات
if (searchBtn && searchInput && !dbSearchForm) {
    searchBtn.addEventListener('click', () => {
        const q = searchInput.value.trim();
        if (q) performSearch(q);
    });
    searchInput.addEventListener('keypress', (e) => {
        if (e.key === 'Enter') {
            const q = searchInput.value.trim();
            if (q) performSearch(q);
        }
    });
}

function performSearch(query) {
    const cleanQ = query.trim().slice(0, 100);
    if (!cleanQ) return;
    const titleSection = document.querySelector('.section-title');
    if (titleSection) titleSection.textContent = `نتائج البحث عن: "${cleanQ}"`;
    const searchUrl = `${BASE_URL}/search/multi?api_key=${API_KEY}&language=ar-SA&query=${encodeURIComponent(cleanQ)}&page=1&include_adult=false`;
    getMovies(searchUrl);
}

if (mainGrid) {
    const urlParams   = new URLSearchParams(window.location.search);
    const currentPage = Math.max(1, parseInt(urlParams.get('page'), 10) || 1);
    const today       = new Date().toISOString().split('T')[0];
    const path        = window.location.pathname.toLowerCase();

    let urlToFetch  = `${BASE_URL}/movie/now_playing?api_key=${API_KEY}&language=ar-SA&page=${currentPage}`;
    let contentType = 'movie';

    if (path.includes('movies.php') || path.includes('movies.html')) {
        urlToFetch = `${BASE_URL}/discover/movie?api_key=${API_KEY}&language=ar-SA&sort_by=primary_release_date.desc&primary_release_date.lte=${today}&page=${currentPage}`;
    } else if (path.includes('series.php') || path.includes('series.html')) {
        urlToFetch = `${BASE_URL}/tv/popular?api_key=${API_KEY}&language=ar-SA&page=${currentPage}`;
        contentType = 'tv';
    } else if (path.includes('wrestling.php') || path.includes('wrestling.html')) {
        urlToFetch = `${BASE_URL}/discover/movie?api_key=${API_KEY}&with_keywords=19321&sort_by=primary_release_date.desc&primary_release_date.lte=${today}&page=${currentPage}`;
    } else if (path.includes('cartoons.php') || path.includes('cartoons.html')) {
        urlToFetch = `${BASE_URL}/discover/movie?with_genres=16&sort_by=popularity.desc&api_key=${API_KEY}&language=ar-SA&page=${currentPage}`;
    }

    setupTmdbPagination(currentPage);
    getMovies(urlToFetch, contentType);
}

function setupTmdbPagination(currentPage) {
    const pageSpan = document.getElementById('current-page');
    const prevBtn  = document.getElementById('prev-btn');
    const nextBtn  = document.getElementById('next-btn');

    if (pageSpan) pageSpan.textContent = String(currentPage);

    if (prevBtn) {
        if (currentPage > 1) {
            prevBtn.classList.remove('disable');
            const prevParams = new URLSearchParams(window.location.search);
            prevParams.set('page', String(currentPage - 1));
            prevBtn.href = `?${prevParams.toString()}`;
        } else {
            prevBtn.classList.add('disable');
            prevBtn.href = '#';
        }
    }

    if (nextBtn) {
        nextBtn.classList.remove('disable');
        const nextParams = new URLSearchParams(window.location.search);
        nextParams.set('page', String(currentPage + 1));
        nextBtn.href = `?${nextParams.toString()}`;
    }
}

async function getMovies(url, typeOverride) {
    try {
        const res  = await fetch(url);
        const data = await res.json();
        const results = Array.isArray(data.results) ? data.results : [];
        const path = window.location.pathname.toLowerCase();

        if (path.includes('wrestling.php') || path.includes('wrestling.html')) {
            results.sort((a, b) => new Date(b.release_date || 0) - new Date(a.release_date || 0));
        }
        if (mainGrid) showMoviesList(results, mainGrid, typeOverride);
    } catch (error) {
        console.error('TMDB Fetch Error:', error);
    }
}

function showMoviesList(movies, container, forcedType) {
    container.textContent = '';

    movies.forEach(movie => {
        const mediaType = movie.media_type || forcedType || 'movie';
        if (mediaType === 'person') return;

        const title  = movie.title || movie.name || 'بدون عنوان';
        const poster = movie.poster_path ? (IMAGE_URL + movie.poster_path) : PLACEHOLDER_IMG;
        const date   = movie.release_date || movie.first_air_date || 'غير معروف';
        const safeId = parseInt(movie.id, 10) || 0;

        const card = document.createElement('div');
        card.className = 'movie-card';
        card.style.cursor = 'pointer';

        const posterBox = document.createElement('div');
        posterBox.className = 'poster-container';

        const img = document.createElement('img');
        img.src = poster;
        img.alt = title;
        img.loading = 'lazy';
        img.onerror = function () {
            this.onerror = null;
            this.src = PLACEHOLDER_IMG;
        };

        const qualitySpan = document.createElement('span');
        qualitySpan.className = 'quality';
        qualitySpan.textContent = mediaType === 'tv' ? 'TV' : 'HD';

        const playBtn = document.createElement('div');
        playBtn.className = 'play-btn';
        playBtn.textContent = '▶';

        posterBox.appendChild(img);
        posterBox.appendChild(qualitySpan);
        posterBox.appendChild(playBtn);

        const infoBox = document.createElement('div');
        infoBox.className = 'movie-info';

        const h3 = document.createElement('h3');
        h3.textContent = title;

        const p = document.createElement('p');
        p.textContent = date;

        infoBox.appendChild(h3);
        infoBox.appendChild(p);

        card.appendChild(posterBox);
        card.appendChild(infoBox);

        card.addEventListener('click', () => {
            window.location.href = `movie-details.html?id=${encodeURIComponent(safeId)}&type=${encodeURIComponent(mediaType)}`;
        });

        container.appendChild(card);
    });
}

// ============================================================
// 3️⃣ صفحة التفاصيل (Movie Details) ℹ️
// ============================================================
const detailsTitle = document.getElementById('details-title');
if (detailsTitle) {
    const params     = new URLSearchParams(window.location.search);
    const isPhpDb    = Boolean(document.getElementById('watch-db-btn'));
    const rawId      = (typeof currentTmdbId !== 'undefined' && Number(currentTmdbId) > 0)
        ? Number(currentTmdbId)
        : (parseInt(params.get('id'), 10) || 0);
    const type       = params.get('type') === 'tv' ? 'tv' : 'movie';

    if (rawId > 0) {
        fetch(`${BASE_URL}/${type}/${rawId}?api_key=${API_KEY}&language=ar-SA`)
            .then(res => res.json())
            .then(async data => {
                if (!data || data.success === false) return;

                let overview = data.overview || '';
                if (!overview) {
                    try {
                        const enRes  = await fetch(`${BASE_URL}/${type}/${rawId}?api_key=${API_KEY}&language=en-US`);
                        const enData = await enRes.json();
                        overview = enData.overview || '';
                    } catch (e) {}
                }

                // في صفحة PHP نحتفظ بعنوان قاعدة البيانات ونكمّل الوصف الإنجليزي فقط لو العربي غير متاح
                if (!isPhpDb) {
                    detailsTitle.textContent = data.title || data.name || detailsTitle.textContent;
                    const posterEl = document.getElementById('details-poster');
                    if (posterEl) posterEl.src = data.poster_path ? (IMAGE_URL + data.poster_path) : PLACEHOLDER_IMG;

                    const dateEl = document.getElementById('details-date');
                    if (dateEl) dateEl.textContent = (data.release_date || data.first_air_date || '--').split('-')[0];

                    const ratingEl = document.getElementById('details-rating');
                    if (ratingEl) ratingEl.textContent = `⭐ ${data.vote_average ? data.vote_average.toFixed(1) : '0.0'}`;

                    const watchBtn = document.getElementById('watch-now-btn');
                    if (watchBtn) watchBtn.href = `watch.html?id=${encodeURIComponent(data.id)}&type=${encodeURIComponent(type)}`;
                }

                const overviewEl = document.getElementById('details-overview');
                if (overviewEl && overview && (!isPhpDb || overviewEl.textContent.includes('بجودات متعددة'))) {
                    overviewEl.textContent = overview;
                }
            })
            .catch(err => console.error('Details TMDB Error:', err));
    }
}

// ============================================================
// 4️⃣ صفحة التحميل والمشاهدة (Watch Page) 📥
// ============================================================
const watchPageTitle = document.getElementById('watch-title');
if (watchPageTitle) {
    const params     = new URLSearchParams(window.location.search);
    const hasDbLinks = Boolean(document.getElementById('real-db-downloads'));
    const tmdbId     = (typeof currentTmdbId !== 'undefined' && Number(currentTmdbId) > 0)
        ? Number(currentTmdbId)
        : (parseInt(params.get('id'), 10) || 0);
    const type       = params.get('type') === 'tv' ? 'tv' : 'movie';

    if (tmdbId > 0) {
        getWatchDetails(tmdbId, type, hasDbLinks);
    } else {
        const overviewEl = document.getElementById('watch-overview');
        if (overviewEl && overviewEl.textContent.trim() === '...') {
            overviewEl.textContent = 'متاح الآن للتحميل والمشاهدة المباشرة بأعلى جودة على موقع All In One.';
        }
    }
}

async function getWatchDetails(id, type, hasDbLinks) {
    try {
        let activeType = type;
        let res        = await fetch(`${BASE_URL}/${activeType}/${id}?api_key=${API_KEY}&language=ar-SA`);
        let movieData  = await res.json();

        // لو العمل مسجل كفيلم وهو مسلسل في TMDB نجرب tv تلقائياً
        if ((!movieData || movieData.success === false || !movieData.poster_path) && activeType === 'movie') {
            const tvRes  = await fetch(`${BASE_URL}/tv/${id}?api_key=${API_KEY}&language=ar-SA`);
            const tvData = await tvRes.json();
            if (tvData && tvData.success !== false && (tvData.poster_path || tvData.name)) {
                movieData  = tvData;
                activeType = 'tv';
            }
        }

        if (!movieData || movieData.success === false) return;

        let overview = movieData.overview || '';
        if (!overview) {
            try {
                const resEn  = await fetch(`${BASE_URL}/${activeType}/${id}?api_key=${API_KEY}&language=en-US`);
                const dataEn = await resEn.json();
                overview = dataEn.overview || 'لا يوجد وصف متاح.';
            } catch (e) {
                overview = 'لا يوجد وصف متاح.';
            }
        }

        // في watch.php نحتفظ بعنوان العمل المسجل في قاعدة البيانات
        if (!hasDbLinks) {
            const titleText = movieData.title || movieData.name || '';
            document.getElementById('watch-title').textContent = titleText;
            document.title = `تحميل: ${titleText}`;
        }

        const posterEl = document.getElementById('watch-poster');
        if (posterEl) {
            posterEl.src = movieData.poster_path ? (IMAGE_URL + movieData.poster_path) : PLACEHOLDER_IMG;
            posterEl.onerror = function () {
                this.onerror = null;
                this.src = PLACEHOLDER_IMG;
            };
        }

        const overviewEl = document.getElementById('watch-overview');
        if (overviewEl) overviewEl.textContent = overview;

        const dateEl = document.getElementById('watch-date');
        if (dateEl) dateEl.textContent = (movieData.release_date || movieData.first_air_date || '--').split('-')[0];

        const ratingEl = document.getElementById('watch-rating');
        if (ratingEl) ratingEl.textContent = movieData.vote_average ? movieData.vote_average.toFixed(1) : '0.0';

        getCast(id, activeType);
        getRecommendations(id, activeType);
    } catch (e) {
        console.error('Watch Details Error:', e);
    }
}

async function getCast(id, type) {
    try {
        const res  = await fetch(`${BASE_URL}/${type}/${id}/credits?api_key=${API_KEY}&language=ar-SA`);
        const data = await res.json();
        const container = document.getElementById('watch-cast');

        if (container && Array.isArray(data.cast)) {
            container.textContent = '';
            data.cast.slice(0, 6).forEach(actor => {
                const imgSrc = actor.profile_path ? (CAST_IMAGE_URL + actor.profile_path) : PLACEHOLDER_IMG;

                const card = document.createElement('div');
                card.className = 'cast-card';

                const img = document.createElement('img');
                img.src = imgSrc;
                img.alt = actor.name || '';
                img.className = 'cast-img';
                img.loading = 'lazy';
                img.onerror = function () {
                    this.onerror = null;
                    this.src = PLACEHOLDER_IMG;
                };

                const nameDiv = document.createElement('div');
                nameDiv.className = 'cast-name';
                nameDiv.textContent = actor.name || '';

                const charDiv = document.createElement('div');
                charDiv.style.fontSize = '12px';
                charDiv.style.color = '#aaa';
                charDiv.textContent = actor.character || '';

                card.appendChild(img);
                card.appendChild(nameDiv);
                card.appendChild(charDiv);
                container.appendChild(card);
            });
        }
    } catch (e) {
        console.error('Cast Fetch Error:', e);
    }
}

async function getRecommendations(id, type) {
    try {
        const res  = await fetch(`${BASE_URL}/${type}/${id}/recommendations?api_key=${API_KEY}&language=ar-SA`);
        const data = await res.json();
        const container = document.getElementById('watch-recommendations');
        if (container && Array.isArray(data.results)) {
            showMoviesList(data.results.slice(0, 5), container, type);
        }
    } catch (e) {
        console.error('Recommendations Fetch Error:', e);
    }
}
