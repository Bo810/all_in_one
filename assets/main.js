// ============================================================
// 1️⃣ الإعدادات والمفاتيح (Configuration) 🔑
// ============================================================
const API_KEY = "69a5732e7325f05ad1e04c5d44edc1c1"; 
const BASE_URL = 'https://api.themoviedb.org/3';
const IMAGE_URL = 'https://image.tmdb.org/t/p/w1280';
const PLACEHOLDER_IMG = 'https://via.placeholder.com/300x450/111111/ffffff?text=All+In+One';

// ============================================================
// 2️⃣ مخزن الروابط اليدوية (My Database) 📥
// ============================================================
const myServerDB = {
    // مثال: فيلم Oppenheimer
    "814776": [ 
        { label: "1080p", size: "3GB", link: "https://google.com", color: "q-1080" }
    ]
    // ضيف أفلامك هنا
};

// ============================================================
// 3️⃣ كود البحث والصفحات الرئيسية (Search & Main Grid) 🔍
// ============================================================
const searchInput = document.getElementById('search-input');
const searchBtn = document.getElementById('search-btn');
const mainGrid = document.getElementById('main-grid');

if (searchBtn && searchInput) {
    searchBtn.addEventListener('click', () => { if (searchInput.value) performSearch(searchInput.value); });
    searchInput.addEventListener('keypress', (e) => { if (e.key === 'Enter' && searchInput.value) performSearch(searchInput.value); });
}

function performSearch(query) {
    const titleSection = document.querySelector('.section-title');
    if(titleSection) titleSection.innerText = `نتائج البحث عن: "${query}"`;
    const searchUrl = `${BASE_URL}/search/multi?api_key=${API_KEY}&language=ar-SA&query=${query}&page=1&include_adult=false`;
    getMovies(searchUrl); 
}

if (mainGrid) {
    const urlParams = new URLSearchParams(window.location.search);
    let currentPage = parseInt(urlParams.get('page')) || 1;
    let today = new Date().toISOString().split('T')[0];

    let urlToFetch = `${BASE_URL}/movie/now_playing?api_key=${API_KEY}&language=ar-SA&page=${currentPage}`;
    let contentType = 'movie'; 

    if (window.location.pathname.includes('movies.html')) {
         urlToFetch = `${BASE_URL}/discover/movie?api_key=${API_KEY}&language=ar-SA&sort_by=primary_release_date.desc&primary_release_date.lte=${today}&page=${currentPage}`;
    } else if (window.location.pathname.includes('series.html')) {
        urlToFetch = `${BASE_URL}/tv/popular?api_key=${API_KEY}&language=ar-SA&page=${currentPage}`;
        contentType = 'tv';
    } else if (window.location.pathname.includes('wrestling.html')) {
        urlToFetch = `${BASE_URL}/discover/movie?api_key=${API_KEY}&with_keywords=19321&sort_by=primary_release_date.desc&primary_release_date.lte=${today}&page=${currentPage}`;
    } else if (window.location.pathname.includes('cartoons.html')) {
        urlToFetch = `${BASE_URL}/discover/movie?with_genres=16&sort_by=popularity.desc&api_key=${API_KEY}&language=ar-SA&page=${currentPage}`;
    }
    getMovies(urlToFetch, contentType);
}

async function getMovies(url, typeOverride) {
    try {
        const res = await fetch(url);
        const data = await res.json();
        let results = data.results || [];
        if (window.location.pathname.includes('wrestling.html')) {
            results.sort((a, b) => new Date(b.release_date) - new Date(a.release_date));
        }
        if (mainGrid) showMoviesList(results, mainGrid, typeOverride);
    } catch (error) { console.log(error); }
}

function showMoviesList(movies, container, forcedType) {
    container.innerHTML = '';
    movies.forEach(movie => {
        let title = movie.title || movie.name; 
        let poster = movie.poster_path ? IMAGE_URL + movie.poster_path : PLACEHOLDER_IMG;
        let date = movie.release_date || movie.first_air_date || 'غير معروف';
        let mediaType = movie.media_type || forcedType || 'movie'; 
        if (mediaType === 'person') return;

        let card = document.createElement('div');
        card.className = 'movie-card';
        card.innerHTML = `
            <div class="poster-container">
                <img src="${poster}" alt="${title}" onerror="this.src='${PLACEHOLDER_IMG}'">
                <span class="quality">${mediaType === 'tv' ? 'TV' : 'HD'}</span>
                <div class="play-btn">▶</div>
            </div>
            <div class="movie-info">
                <h3>${title}</h3>
                <p>${date}</p>
            </div>`;
        card.addEventListener('click', () => {
            window.location.href = `movie-details.html?id=${movie.id}&type=${mediaType}`;
        });
        container.appendChild(card);
    });
}

// ============================================================
// 4️⃣ صفحة التفاصيل (Movie Details) ℹ️
// ============================================================
const detailsTitle = document.getElementById('details-title');
if(detailsTitle) {
    const params = new URLSearchParams(window.location.search);
    const id = params.get('id');
    const type = params.get('type') || 'movie'; 
    if(id) {
        fetch(`${BASE_URL}/${type}/${id}?api_key=${API_KEY}&language=ar-SA`)
            .then(res => res.json())
            .then(async data => {
                let overview = data.overview;
                if (!overview) {
                    try {
                        let enRes = await fetch(`${BASE_URL}/${type}/${id}?api_key=${API_KEY}&language=en-US`);
                        let enData = await enRes.json();
                        overview = enData.overview || "لا يوجد وصف متاح.";
                    } catch(e) {}
                }
                detailsTitle.innerText = data.title || data.name;
                if(document.getElementById('details-overview')) document.getElementById('details-overview').innerText = overview;
                if(document.getElementById('details-poster')) document.getElementById('details-poster').src = data.poster_path ? IMAGE_URL + data.poster_path : PLACEHOLDER_IMG;
                if(document.getElementById('details-date')) document.getElementById('details-date').innerText = (data.release_date || data.first_air_date || '--').split('-')[0];
                if(document.getElementById('details-rating')) document.getElementById('details-rating').innerText = `⭐ ${data.vote_average ? data.vote_average.toFixed(1) : '0'}`;
                
                const watchBtn = document.getElementById('watch-now-btn');
                if(watchBtn) watchBtn.href = `watch.html?id=${data.id}&type=${type}`;
            });
    }
}

// ============================================================
// 5️⃣ صفحة التحميل (Watch Page) + الزراير 📥
// ============================================================
const watchPageTitle = document.getElementById('watch-title'); 
if (watchPageTitle) {
    const params = new URLSearchParams(window.location.search);
    const id = params.get('id');
    const type = params.get('type') || 'movie';
    if(id) getWatchDetails(id, type);
}

async function getWatchDetails(id, type) {
    try {
        let res = await fetch(`${BASE_URL}/${type}/${id}?api_key=${API_KEY}&language=ar-SA`);
        let movieData = await res.json();
        
        let overview = movieData.overview;
        if (!overview) {
            try {
                let resEn = await fetch(`${BASE_URL}/${type}/${id}?api_key=${API_KEY}&language=en-US`);
                let dataEn = await resEn.json();
                overview = dataEn.overview || "لا يوجد وصف متاح.";
            } catch(e) {}
        }

        document.getElementById('watch-title').innerText = movieData.title || movieData.name;
        document.getElementById('watch-poster').src = movieData.poster_path ? IMAGE_URL + movieData.poster_path : PLACEHOLDER_IMG;
        document.getElementById('watch-overview').innerText = overview;
        document.getElementById('watch-date').innerText = (movieData.release_date || movieData.first_air_date || '--').split('-')[0];
        document.getElementById('watch-rating').innerText = movieData.vote_average ? movieData.vote_average.toFixed(1) : '0';
        document.title = `تحميل: ${movieData.title || movieData.name}`;

        // رسم الزراير
        const dlContainer = document.getElementById('watch-downloads');
        if (dlContainer) {
            dlContainer.innerHTML = "";
            const strID = String(id);
            const realLinks = myServerDB[strID] || [];

            const qualities = [
                { label: "1080p", size: "3GB~",  color: "q-1080" },
                { label: "720p",  size: "1.5GB~", color: "q-720" },
                { label: "480p",  size: "700MB~", color: "q-480" }
            ];

            qualities.forEach(q => {
                const found = realLinks.find(link => link.label.includes(q.label));
                // لو مفيش رابط، بنوديه للصفحة الرئيسية بعد الإعلان
                let destination = "index.php"; 
                let size = q.size;

                if (found) {
                    destination = found.link;
                    size = found.size;
                }

                dlContainer.innerHTML += `
                    <button onclick="openAdModal('${destination}')" class="dl-btn ${q.color}" style="cursor:pointer; width:100%; border:none;">
                        <span class="dl-label">تحميل ${q.label}</span>
                        <span class="dl-size">${size}</span>
                        <span class="dl-icon">⏱️</span>
                    </button>
                `;
            });
        }
        getCast(id, type);
        getRecommendations(id, type);
    } catch (e) { console.error(e); }
}

async function getCast(id, type) {
    let res = await fetch(`${BASE_URL}/${type}/${id}/credits?api_key=${API_KEY}&language=ar-SA`);
    let data = await res.json();
    let container = document.getElementById('watch-cast');
    if (container && data.cast) {
        container.innerHTML = "";
        data.cast.slice(0, 6).forEach(actor => {
            let img = actor.profile_path ? IMAGE_URL + actor.profile_path : PLACEHOLDER_IMG;
            container.innerHTML += `
                <div class="cast-card">
                    <img src="${img}" class="cast-img" onerror="this.src='${PLACEHOLDER_IMG}'">
                    <div class="cast-name">${actor.name}</div>
                    <div style="font-size:12px; color:#aaa">${actor.character || ''}</div>
                </div>`;
        });
    }
}

async function getRecommendations(id, type) {
    let res = await fetch(`${BASE_URL}/${type}/${id}/recommendations?api_key=${API_KEY}&language=ar-SA`);
    let data = await res.json();
    let container = document.getElementById('watch-recommendations');
    if (container && data.results) {
        showMoviesList(data.results.slice(0, 5), container, type);
    }
}

// ============================================================
// 6️⃣ منطق النافذة المنبثقة (Modal & Timer) ⏳
// ============================================================
let countdownInterval; 

function openAdModal(link) {
    const modal = document.getElementById('ad-modal');
    if (!modal) {
        // أمان لو النافذة مش موجودة
        window.open(link, '_blank');
        return;
    }

    const timerSpan = document.getElementById('countdown');
    const timerMsg = document.getElementById('timer-msg');
    const finalBtn = document.getElementById('final-download-btn');
    
    // فتح النافذة
    modal.style.display = 'flex';
    finalBtn.style.display = 'none';
    timerMsg.style.display = 'block';
    
    // العداد
    let timeLeft = 10;
    timerSpan.innerText = timeLeft;
    finalBtn.href = link;
    
    finalBtn.onclick = function() {
        setTimeout(() => { modal.style.display = 'none'; }, 500);
    };

    clearInterval(countdownInterval);
    countdownInterval = setInterval(() => {
        timeLeft--;
        timerSpan.innerText = timeLeft;
        if (timeLeft <= 0) {
            clearInterval(countdownInterval);
            timerMsg.style.display = 'none';
            finalBtn.style.display = 'flex'; 
        }
    }, 1000);
    // ============================================================
// 7️⃣ ربط أفلام قاعدة البيانات ببوسترات TMDB وصفحة التحميل 🔗
// ============================================================
document.addEventListener("DOMContentLoaded", () => {
    // 1. دمج الروابط المضافة من لوحة التحكم داخل myServerDB تلقائياً
    try {
        const savedMovies = JSON.parse(localStorage.getItem('customMoviesDB') || '[]');
        savedMovies.forEach(m => {
            if (m.tmdb_id && parseInt(m.tmdb_id) > 0) {
                myServerDB[String(m.tmdb_id)] = [
                    { label: "1080p", size: "متاح الآن", link: m.download_link, color: "q-1080" },
                    { label: "720p",  size: "متاح الآن", link: m.download_link, color: "q-720" },
                    { label: "480p",  size: "متاح الآن", link: m.download_link, color: "q-480" }
                ];
            }
        });
    } catch (e) { console.error(e); }

    // 2. جلب البوستر الحقيقي لأفلام قاعدة البيانات في الصفحة الرئيسية
    const dbCards = document.querySelectorAll('.movie-card[data-tmdb-id]');
    dbCards.forEach(async (card) => {
        const tmdbId = card.getAttribute('data-tmdb-id');
        if (tmdbId && parseInt(tmdbId) > 0) {
            try {
                const res = await fetch(`${BASE_URL}/movie/${tmdbId}?api_key=${API_KEY}&language=ar-SA`);
                const data = await res.json();
                if (data.poster_path) {
                    const img = card.querySelector('.db-poster');
                    if (img) img.src = IMAGE_URL + data.poster_path;
                }
            } catch (err) {}
        }
    });
});

// ============================================================
// 7️⃣ جلب بوسترات أفلامك الحصرية لو تم تحديد TMDB ID
// ============================================================
document.addEventListener("DOMContentLoaded", () => {
    const customImgs = document.querySelectorAll('.db-custom-poster');
    customImgs.forEach(async (img) => {
        const tmdbId = parseInt(img.getAttribute('data-id'));
        if (tmdbId && tmdbId > 0) {
            try {
                const res = await fetch(`${BASE_URL}/movie/${tmdbId}?api_key=${API_KEY}&language=ar-SA`);
                if (res.ok) {
                    const data = await res.json();
                    if (data.poster_path) {
                        img.src = IMAGE_URL + data.poster_path;
                    }
                }
            } catch (err) {
                console.log("تعذر جلب بوستر الفيلم:", tmdbId);
            }
        }
    });
});


}