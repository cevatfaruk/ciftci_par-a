/**
 * Çiftçi Parça - Ana JavaScript Dosyası (index.html için)
 */

let currentUser = null;
let products = [];
let currentCategory = '';
let currentSearch = '';
let currentSort = 'created_at';
let currentSortDir = 'DESC';
let currentPage = 1;

// Sayfa yüklendiğinde
document.addEventListener('DOMContentLoaded', async () => {
    await checkAuth();
    await loadProducts();
    setupEventListeners();
});

async function checkAuth() {
    try {
        const user = await api.checkSession();
        if (user) {
            currentUser = user;
            updateAuthUI();
        }
    } catch (error) {
        console.error('Auth check error:', error);
    }
}

function updateAuthUI() {
    const loginBtn = document.getElementById('loginBtn');
    const registerBtn = document.getElementById('registerBtn');
    const userMenu = document.getElementById('userMenu');
    const userName = document.getElementById('userName');

    if (currentUser) {
        if (loginBtn) loginBtn.style.display = 'none';
        if (registerBtn) registerBtn.style.display = 'none';
        if (userMenu) userMenu.style.display = 'block';
        if (userName) userName.textContent = currentUser.name;
    } else {
        if (loginBtn) loginBtn.style.display = 'block';
        if (registerBtn) registerBtn.style.display = 'block';
        if (userMenu) userMenu.style.display = 'none';
    }
}

function setupEventListeners() {
    // Kategori filtreleri
    document.querySelectorAll('.category-filter').forEach(btn => {
        btn.addEventListener('click', (e) => {
            currentCategory = e.target.dataset.category || '';
            currentPage = 1;
            loadProducts();
        });
    });

    // Arama
    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        let searchTimeout;
        searchInput.addEventListener('input', (e) => {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                currentSearch = e.target.value;
                currentPage = 1;
                loadProducts();
            }, 500);
        });
    }

    // Sıralama
    const sortSelect = document.getElementById('sortSelect');
    if (sortSelect) {
        sortSelect.addEventListener('change', (e) => {
            const [sort, dir] = e.target.value.split('_');
            currentSort = sort;
            currentSortDir = dir;
            currentPage = 1;
            loadProducts();
        });
    }

    // Login/Register modalları
    setupModals();
}

function setupModals() {
    const loginModal = document.getElementById('loginModal');
    const registerModal = document.getElementById('registerModal');
    const loginBtn = document.getElementById('loginBtn');
    const registerBtn = document.getElementById('registerBtn');
    const closeBtns = document.querySelectorAll('.close-modal');

    if (loginBtn) {
        loginBtn.addEventListener('click', () => {
            if (loginModal) loginModal.style.display = 'block';
        });
    }

    if (registerBtn) {
        registerBtn.addEventListener('click', () => {
            if (registerModal) registerModal.style.display = 'block';
        });
    }

    closeBtns.forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.target.closest('.modal').style.display = 'none';
        });
    });

    // Login form
    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
        loginForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const email = document.getElementById('loginEmail').value;
            const password = document.getElementById('loginPassword').value;
            await handleLogin(email, password);
        });
    }

    // Register form
    const registerForm = document.getElementById('registerForm');
    if (registerForm) {
        registerForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const name = document.getElementById('registerName').value;
            const email = document.getElementById('registerEmail').value;
            const password = document.getElementById('registerPassword').value;
            await handleRegister(name, email, password);
        });
    }
}

async function handleLogin(email, password) {
    try {
        const result = await api.login(email, password);
        currentUser = result.user;
        updateAuthUI();
        document.getElementById('loginModal').style.display = 'none';
        showMessage('Giriş başarılı!', 'success');
        await loadProducts();
    } catch (error) {
        showMessage(error.message, 'error');
    }
}

async function handleRegister(name, email, password) {
    try {
        const result = await api.register(name, email, password);
        currentUser = result.user;
        updateAuthUI();
        document.getElementById('registerModal').style.display = 'none';
        showMessage('Kayıt başarılı!', 'success');
        await loadProducts();
    } catch (error) {
        showMessage(error.message, 'error');
    }
}

async function handleLogout() {
    await api.logout();
    currentUser = null;
    updateAuthUI();
    showMessage('Çıkış yapıldı', 'success');
    await loadProducts();
}

async function loadProducts() {
    try {
        const filters = {
            category: currentCategory,
            search: currentSearch,
            order_by: currentSort,
            order_dir: currentSortDir,
            page: currentPage,
            limit: 12
        };

        const result = await api.getProducts(filters);
        products = result.products;
        displayProducts(products);
        updatePagination(result.pagination);
    } catch (error) {
        console.error('Load products error:', error);
        showMessage('Ürünler yüklenemedi', 'error');
    }
}

function displayProducts(products) {
    const container = document.getElementById('productsContainer');
    if (!container) return;

    if (products.length === 0) {
        container.innerHTML = '<p class="no-products">Ürün bulunamadı.</p>';
        return;
    }

    container.innerHTML = products.map(product => `
        <div class="product-card" onclick="window.location.href='product-detail.html?id=${product.id}'">
            <div class="product-image">
                ${product.is_image && product.image_url 
                    ? `<img src="${escapeHtml(product.image_url)}" alt="${escapeHtml(product.name)}">`
                    : `<div class="product-emoji">${product.emoji || '🌾'}</div>`
                }
            </div>
            <div class="product-info">
                <h3>${escapeHtml(product.name)}</h3>
                <p class="product-category">${getCategoryName(product.category)}</p>
                <p class="product-price">${formatPrice(product.price)}</p>
                ${currentUser ? `
                    <button class="btn-add-cart" onclick="event.stopPropagation(); addToCart(${product.id})">
                        Sepete Ekle
                    </button>
                ` : `
                    <button class="btn-add-cart" onclick="event.stopPropagation(); showMessage('Sepete eklemek için giriş yapın', 'error')">
                        Sepete Ekle
                    </button>
                `}
            </div>
        </div>
    `).join('');
}

function updatePagination(pagination) {
    const paginationEl = document.getElementById('pagination');
    if (!paginationEl) return;

    if (pagination.pages <= 1) {
        paginationEl.innerHTML = '';
        return;
    }

    let html = '';
    if (currentPage > 1) {
        html += `<button onclick="changePage(${currentPage - 1})">Önceki</button>`;
    }
    html += `<span>Sayfa ${currentPage} / ${pagination.pages}</span>`;
    if (currentPage < pagination.pages) {
        html += `<button onclick="changePage(${currentPage + 1})">Sonraki</button>`;
    }

    paginationEl.innerHTML = html;
}

function changePage(page) {
    currentPage = page;
    loadProducts();
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

async function addToCart(productId) {
    if (!currentUser) {
        showMessage('Sepete eklemek için giriş yapın', 'error');
        return;
    }

    try {
        await api.addToCart(currentUser.id, productId, 1);
        showMessage('Ürün sepete eklendi!', 'success');
    } catch (error) {
        showMessage(error.message, 'error');
    }
}

function getCategoryName(category) {
    const names = {
        'tohum': 'Tohum',
        'gubre': 'Gübre',
        'aletler': 'Aletler',
        'sulama': 'Sulama'
    };
    return names[category] || category;
}

function formatPrice(price) {
    return new Intl.NumberFormat('tr-TR', {
        style: 'currency',
        currency: 'TRY'
    }).format(price);
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function showMessage(message, type = 'info') {
    // Basit mesaj gösterimi (toast benzeri)
    const messageEl = document.createElement('div');
    messageEl.className = `message message-${type}`;
    messageEl.textContent = message;
    messageEl.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        padding: 15px 20px;
        background: ${type === 'success' ? '#4caf50' : type === 'error' ? '#f44336' : '#2196f3'};
        color: white;
        border-radius: 5px;
        z-index: 10000;
        animation: slideIn 0.3s;
    `;
    document.body.appendChild(messageEl);

    setTimeout(() => {
        messageEl.style.animation = 'slideOut 0.3s';
        setTimeout(() => messageEl.remove(), 300);
    }, 3000);
}

// Global functions
window.handleLogout = handleLogout;
window.addToCart = addToCart;
window.changePage = changePage;
