const NewsState = { category: 'all', page: 1 };

function esc(s) {
  return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function fmtDate(d) {
  if (!d) return '';
  const dt = new Date(d.replace(' ', 'T'));
  if (isNaN(dt.getTime())) return d.slice(0, 10);
  return dt.toLocaleDateString('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric' });
}

function selectCategory(slug) {
  NewsState.category = slug;
  loadNewsList(1);
}

function resetNewsFilter() {
  NewsState.category = 'all';
  const inp = document.getElementById('newsSearchInput');
  if (inp) inp.value = '';
  loadNewsList(1);
}

async function loadNewsList(page = 1) {
  NewsState.page = page;
  const q = document.getElementById('newsSearchInput')?.value.trim() || '';
  const sort = document.getElementById('newsSortSelect')?.value || 'newest';
  const params = new URLSearchParams({ category: NewsState.category, q, sort, page, limit: 6 });

  const res = await fetch(`api/news.php?${params.toString()}`);
  const json = await res.json();
  if (!json.success) return;

  renderCategories(json.categories || []);
  renderFeatured(json.featured || []);
  renderPostsGrid(json.data || []);
  renderPagination(json.pagination || { page: 1, total_pages: 1 });
}

function renderCategories(cats) {
  const box = document.getElementById('categoryPills');
  if (!box) return;
  const allBtn = `<button onclick="selectCategory('all')" class="px-3.5 py-2 rounded-full text-xs font-bold transition border ${NewsState.category === 'all' ? 'bg-rose-600 text-white border-rose-600 shadow-sm' : 'bg-white text-stone-700 border-stone-200 hover:border-rose-300'}">Tất cả</button>`;
  box.innerHTML = allBtn + cats.map(c => `
    <button onclick="selectCategory('${esc(c.slug)}')" class="px-3.5 py-2 rounded-full text-xs font-bold transition border ${NewsState.category === c.slug ? 'bg-rose-600 text-white border-rose-600 shadow-sm' : 'bg-white text-stone-700 border-stone-200 hover:border-rose-300'}">
      ${esc(c.name)} <span class="opacity-70">(${c.post_count || 0})</span>
    </button>
  `).join('');
}

function renderFeatured(items) {
  const sec = document.getElementById('featuredSection');
  const grid = document.getElementById('featuredPostsGrid');
  if (!sec || !grid) return;
  if (!items.length || NewsState.category !== 'all' || (document.getElementById('newsSearchInput')?.value.trim() || '') !== '') {
    sec.classList.add('hidden');
    return;
  }
  sec.classList.remove('hidden');
  grid.innerHTML = items.slice(0, 2).map(p => `
    <article onclick="openArticleDetail('${esc(p.slug)}')" class="cursor-pointer group bg-white rounded-3xl border border-amber-200/80 overflow-hidden shadow-sm hover:shadow-md transition flex flex-col sm:flex-row">
      <div class="sm:w-56 h-52 sm:h-auto shrink-0 overflow-hidden bg-rose-50">
        <img src="${esc(p.thumbnail || 'uploads/products/bouquets/PRD005/main.webp')}" alt="${esc(p.title)}" class="w-full h-full object-cover group-hover:scale-105 transition duration-500" />
      </div>
      <div class="p-6 flex flex-col justify-between space-y-3">
        <div class="space-y-2">
          <div class="flex items-center justify-between gap-2 text-[11px]">
            <span class="px-2.5 py-0.5 rounded-full bg-rose-50 text-rose-700 font-bold border border-rose-200">${esc(p.category_name)}</span>
            <span class="text-stone-400 font-mono">${fmtDate(p.published_at || p.created_at)}</span>
          </div>
          <h3 class="font-serif-title text-lg font-bold text-stone-900 group-hover:text-rose-600 transition line-clamp-2">${esc(p.title)}</h3>
          <p class="text-xs text-stone-600 line-clamp-2 leading-relaxed">${esc(p.excerpt || '')}</p>
        </div>
        <span class="inline-flex items-center gap-1 text-xs font-bold text-rose-600">Đọc thêm <i class="ph ph-arrow-right"></i></span>
      </div>
    </article>
  `).join('');
}

function renderPostsGrid(posts) {
  const grid = document.getElementById('newsPostsGrid');
  const empty = document.getElementById('newsEmptyState');
  if (!grid || !empty) return;
  if (!posts.length) {
    grid.innerHTML = '';
    empty.classList.remove('hidden');
    return;
  }
  empty.classList.add('hidden');
  grid.innerHTML = posts.map(p => `
    <article onclick="openArticleDetail('${esc(p.slug)}')" class="cursor-pointer group bg-white rounded-3xl border border-stone-200/80 overflow-hidden shadow-sm hover:shadow-md transition flex flex-col">
      <div class="h-52 overflow-hidden bg-rose-50">
        <img src="${esc(p.thumbnail || 'uploads/products/bouquets/PRD005/main.webp')}" alt="${esc(p.title)}" class="w-full h-full object-cover group-hover:scale-105 transition duration-500" />
      </div>
      <div class="p-5 flex-1 flex flex-col justify-between space-y-3">
        <div class="space-y-2">
          <div class="flex items-center justify-between gap-2 text-[11px]">
            <span class="px-2.5 py-0.5 rounded-full bg-[#FAF6F0] text-amber-800 font-bold border border-amber-200/80">${esc(p.category_name)}</span>
            <span class="text-stone-400 font-mono">${fmtDate(p.published_at || p.created_at)}</span>
          </div>
          <h3 class="font-serif-title text-base font-bold text-stone-900 group-hover:text-rose-600 transition line-clamp-2">${esc(p.title)}</h3>
          <p class="text-xs text-stone-600 line-clamp-3 leading-relaxed">${esc(p.excerpt || '')}</p>
        </div>
        <span class="inline-flex items-center gap-1 text-xs font-bold text-rose-600 pt-1">Đọc bài viết <i class="ph ph-arrow-right"></i></span>
      </div>
    </article>
  `).join('');
}

function renderPagination(pg) {
  const box = document.getElementById('newsPagination');
  if (!box) return;
  if ((pg.total_pages || 1) <= 1) { box.innerHTML = ''; return; }
  let html = '';
  for (let i = 1; i <= pg.total_pages; i++) {
    html += `<button onclick="loadNewsList(${i})" class="w-9 h-9 rounded-xl text-xs font-bold border transition ${i === pg.page ? 'bg-rose-600 text-white border-rose-600' : 'bg-white text-stone-700 border-stone-200 hover:border-rose-300'}">${i}</button>`;
  }
  box.innerHTML = html;
}

async function openArticleDetail(slug, pushUrl = true) {
  const res = await fetch(`api/news.php?slug=${encodeURIComponent(slug)}`);
  const json = await res.json();
  if (!json.success || !json.data) {
    showListView();
    return;
  }
  const p = json.data;
  if (pushUrl) {
    window.history.pushState({ slug }, '', `news.html?slug=${encodeURIComponent(slug)}`);
  }
  document.getElementById('newsListView').classList.add('hidden');
  document.getElementById('newsDetailView').classList.remove('hidden');
  window.scrollTo({ top: 0, behavior: 'smooth' });

  document.title = `${p.title} | Tin Tức Hoa Bloomora`;
  document.getElementById('newsArticleContainer').innerHTML = `
    <div class="h-64 sm:h-96 overflow-hidden bg-rose-50">
      <img src="${esc(p.thumbnail || 'uploads/products/bouquets/PRD005/main.webp')}" alt="${esc(p.title)}" class="w-full h-full object-cover" />
    </div>
    <div class="p-6 sm:p-10 space-y-5">
      <div class="flex flex-wrap items-center gap-3 text-xs">
        <span class="px-3 py-1 rounded-full bg-rose-50 text-rose-700 font-bold border border-rose-200">${esc(p.category_name)}</span>
        <span class="text-stone-500 flex items-center gap-1"><i class="ph ph-user"></i> ${esc(p.author_name || 'Ban Biên Tập Bloomora')}</span>
        <span class="text-stone-400 font-mono flex items-center gap-1"><i class="ph ph-calendar"></i> ${fmtDate(p.published_at || p.created_at)}</span>
      </div>
      <h1 class="font-serif-title text-2xl sm:text-4xl font-bold text-stone-900 leading-tight">${esc(p.title)}</h1>
      ${p.excerpt ? `<p class="text-sm sm:text-base text-stone-600 italic border-l-4 border-rose-300 pl-4 py-1 bg-[#FFF9F4] rounded-r-xl">${esc(p.excerpt)}</p>` : ''}
      <div class="article-prose text-sm sm:text-base pt-2">${p.content}</div>
    </div>
  `;

  const rel = json.related || [];
  const relGrid = document.getElementById('relatedPostsGrid');
  const relSec = document.getElementById('relatedPostsSection');
  if (!rel.length) {
    relSec.classList.add('hidden');
  } else {
    relSec.classList.remove('hidden');
    relGrid.innerHTML = rel.map(r => `
      <article onclick="openArticleDetail('${esc(r.slug)}')" class="cursor-pointer bg-white rounded-2xl border border-stone-200/80 overflow-hidden shadow-xs hover:shadow-md transition">
        <img src="${esc(r.thumbnail || 'uploads/products/bouquets/PRD005/main.webp')}" alt="${esc(r.title)}" class="w-full h-36 object-cover" />
        <div class="p-4 space-y-1.5">
          <span class="text-[10px] font-bold text-amber-800 uppercase">${esc(r.category_name)}</span>
          <h4 class="font-serif-title text-sm font-bold text-stone-900 line-clamp-2 hover:text-rose-600">${esc(r.title)}</h4>
          <p class="text-[11px] text-stone-400 font-mono">${fmtDate(r.published_at)}</p>
        </div>
      </article>
    `).join('');
  }
}

function showListView() {
  window.history.pushState({}, '', 'news.html');
  document.title = 'Tin Tức Hoa | Bloomora Florist — Thế Giới Hoa Tươi';
  document.getElementById('newsDetailView').classList.add('hidden');
  document.getElementById('newsListView').classList.remove('hidden');
  loadNewsList(NewsState.page);
}

window.addEventListener('popstate', () => {
  const slug = new URLSearchParams(window.location.search).get('slug');
  if (slug) openArticleDetail(slug, false);
  else showListView();
});

document.addEventListener('DOMContentLoaded', () => {
  const slug = new URLSearchParams(window.location.search).get('slug');
  if (slug) openArticleDetail(slug, false);
  else loadNewsList(1);
});
