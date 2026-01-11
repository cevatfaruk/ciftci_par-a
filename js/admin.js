/**
 * Çiftçi Parça - Admin Panel JavaScript
 */

let adminUser = null;

document.addEventListener('DOMContentLoaded', async () => {
    await checkAdminAuth();
    setupEventListeners();
});

async function checkAdminAuth() {
    try {
        const admin = await api.checkAdminSession();
        if (admin) {
            adminUser = admin;
            showAdminPanel();
            await loadDashboard();
        } else {
            showLoginForm();
        }
    } catch (error) {
        showLoginForm();
    }
}

function showLoginForm() {
    document.getElementById('adminLogin').style.display = 'block';
    document.getElementById('adminPanel').style.display = 'none';
}

function showAdminPanel() {
    document.getElementById('adminLogin').style.display = 'none';
    document.getElementById('adminPanel').style.display = 'block';
}

function setupEventListeners() {
    // Login form
    const loginForm = document.getElementById('adminLoginForm');
    if (loginForm) {
        loginForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const email = document.getElementById('adminEmail').value;
            const password = document.getElementById('adminPassword').value;
            await handleAdminLogin(email, password);
        });
    }

    // Logout
    const logoutBtn = document.getElementById('adminLogoutBtn');
    if (logoutBtn) {
        logoutBtn.addEventListener('click', handleAdminLogout);
    }

    // Tab navigation
    document.querySelectorAll('.admin-tab').forEach(tab => {
        tab.addEventListener('click', (e) => {
            const tabName = e.target.dataset.tab;
            switchTab(tabName);
        });
    });
}

async function handleAdminLogin(email, password) {
    try {
        const result = await api.adminLogin(email, password);
        adminUser = result.admin;
        showAdminPanel();
        await loadDashboard();
        showMessage('Admin girişi başarılı!', 'success');
    } catch (error) {
        showMessage(error.message, 'error');
    }
}

async function handleAdminLogout() {
    await api.adminLogout();
    adminUser = null;
    showLoginForm();
    showMessage('Çıkış yapıldı', 'success');
}

function switchTab(tabName) {
    // Tüm tab içeriklerini gizle
    document.querySelectorAll('.tab-content').forEach(content => {
        content.style.display = 'none';
    });

    // Tüm tab butonlarını pasif yap
    document.querySelectorAll('.admin-tab').forEach(tab => {
        tab.classList.remove('active');
    });

    // Seçili tab'ı göster
    const tabContent = document.getElementById(`${tabName}Tab`);
    const tabBtn = document.querySelector(`[data-tab="${tabName}"]`);

    if (tabContent) tabContent.style.display = 'block';
    if (tabBtn) tabBtn.classList.add('active');

    // Tab'a göre veri yükle
    switch (tabName) {
        case 'dashboard':
            loadDashboard();
            break;
        case 'users':
            loadUsers();
            break;
        case 'orders':
            loadOrders();
            break;
        case 'products':
            loadPendingProducts();
            break;
    }
}

async function loadDashboard() {
    try {
        const result = await api.getAdminStats();
        const stats = result.stats;

        document.getElementById('statProducts').textContent = stats.total_products;
        document.getElementById('statUsers').textContent = stats.total_users;
        document.getElementById('statOrders').textContent = stats.total_orders;
        document.getElementById('statRevenue').textContent = formatPrice(stats.total_revenue);
        document.getElementById('statPending').textContent = stats.pending_products;
    } catch (error) {
        console.error('Load dashboard error:', error);
        showMessage('Dashboard yüklenemedi', 'error');
    }
}

async function loadUsers() {
    try {
        const result = await api.getAdminUsers();
        const users = result.users;

        const container = document.getElementById('usersList');
        if (!container) return;

        container.innerHTML = users.map(user => `
            <tr>
                <td>${escapeHtml(user.name)}</td>
                <td>${escapeHtml(user.email)}</td>
                <td>${escapeHtml(user.phone || '-')}</td>
                <td>${formatDate(user.created_at)}</td>
                <td>
                    ${user.is_banned 
                        ? '<span class="badge badge-danger">Banlı</span>'
                        : '<span class="badge badge-success">Aktif</span>'
                    }
                </td>
                <td>
                    ${!user.is_banned 
                        ? `<button class="btn btn-sm btn-danger" onclick="banUser(${user.id})">Banla</button>`
                        : `<button class="btn btn-sm btn-success" onclick="unbanUser(${user.id})">Ban Kaldır</button>`
                    }
                    <button class="btn btn-sm btn-danger" onclick="deleteUser(${user.id})">Sil</button>
                </td>
            </tr>
        `).join('');
    } catch (error) {
        console.error('Load users error:', error);
        showMessage('Kullanıcılar yüklenemedi', 'error');
    }
}

async function loadOrders() {
    try {
        const result = await api.getAdminOrders();
        const orders = result.orders;

        const container = document.getElementById('ordersList');
        if (!container) return;

        container.innerHTML = orders.map(order => `
            <tr>
                <td>#${order.id}</td>
                <td>${escapeHtml(order.user_name)}</td>
                <td>${escapeHtml(order.user_email)}</td>
                <td>${formatPrice(order.total_amount)}</td>
                <td>${order.item_count}</td>
                <td>
                    <select class="form-control" onchange="updateOrderStatus(${order.id}, this.value)">
                        <option value="pending" ${order.status === 'pending' ? 'selected' : ''}>Beklemede</option>
                        <option value="processing" ${order.status === 'processing' ? 'selected' : ''}>İşleniyor</option>
                        <option value="shipped" ${order.status === 'shipped' ? 'selected' : ''}>Kargoda</option>
                        <option value="delivered" ${order.status === 'delivered' ? 'selected' : ''}>Teslim Edildi</option>
                        <option value="cancelled" ${order.status === 'cancelled' ? 'selected' : ''}>İptal</option>
                    </select>
                </td>
                <td>${formatDate(order.created_at)}</td>
            </tr>
        `).join('');
    } catch (error) {
        console.error('Load orders error:', error);
        showMessage('Siparişler yüklenemedi', 'error');
    }
}

async function loadPendingProducts() {
    try {
        const result = await api.getPendingProducts();
        const products = result.products;

        const container = document.getElementById('pendingProductsList');
        if (!container) return;

        if (products.length === 0) {
            container.innerHTML = '<tr><td colspan="6">Onay bekleyen ürün yok.</td></tr>';
            return;
        }

        container.innerHTML = products.map(product => `
            <tr>
                <td>${escapeHtml(product.name)}</td>
                <td>${getCategoryName(product.category)}</td>
                <td>${formatPrice(product.price)}</td>
                <td>${escapeHtml(product.user_name || 'Admin')}</td>
                <td>${formatDate(product.created_at)}</td>
                <td>
                    <button class="btn btn-sm btn-success" onclick="approveProduct(${product.id})">Onayla</button>
                    <button class="btn btn-sm btn-danger" onclick="rejectProduct(${product.id})">Reddet</button>
                </td>
            </tr>
        `).join('');
    } catch (error) {
        console.error('Load pending products error:', error);
        showMessage('Ürünler yüklenemedi', 'error');
    }
}

async function approveProduct(productId) {
    try {
        await api.approveProduct(productId);
        showMessage('Ürün onaylandı', 'success');
        await loadPendingProducts();
        await loadDashboard();
    } catch (error) {
        showMessage(error.message, 'error');
    }
}

async function rejectProduct(productId) {
    if (!confirm('Bu ürünü reddetmek istediğinize emin misiniz?')) {
        return;
    }

    try {
        await api.rejectProduct(productId);
        showMessage('Ürün reddedildi', 'success');
        await loadPendingProducts();
        await loadDashboard();
    } catch (error) {
        showMessage(error.message, 'error');
    }
}

async function updateOrderStatus(orderId, status) {
    try {
        await api.updateOrderStatus(orderId, status);
        showMessage('Sipariş durumu güncellendi', 'success');
        await loadOrders();
        await loadDashboard();
    } catch (error) {
        showMessage(error.message, 'error');
    }
}

async function banUser(userId) {
    if (!confirm('Bu kullanıcıyı banlamak istediğinize emin misiniz?')) {
        return;
    }

    try {
        await api.banUser(userId);
        showMessage('Kullanıcı banlandı', 'success');
        await loadUsers();
    } catch (error) {
        showMessage(error.message, 'error');
    }
}

async function unbanUser(userId) {
    try {
        await api.unbanUser(userId);
        showMessage('Ban kaldırıldı', 'success');
        await loadUsers();
    } catch (error) {
        showMessage(error.message, 'error');
    }
}

async function deleteUser(userId) {
    if (!confirm('Bu kullanıcıyı silmek istediğinize emin misiniz? Bu işlem geri alınamaz!')) {
        return;
    }

    try {
        await api.deleteUser(userId);
        showMessage('Kullanıcı silindi', 'success');
        await loadUsers();
        await loadDashboard();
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

function formatDate(dateString) {
    const date = new Date(dateString);
    return new Intl.DateTimeFormat('tr-TR', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    }).format(date);
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function showMessage(message, type = 'info') {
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
    `;
    document.body.appendChild(messageEl);

    setTimeout(() => messageEl.remove(), 3000);
}

// Global functions
window.approveProduct = approveProduct;
window.rejectProduct = rejectProduct;
window.updateOrderStatus = updateOrderStatus;
window.banUser = banUser;
window.unbanUser = unbanUser;
window.deleteUser = deleteUser;
