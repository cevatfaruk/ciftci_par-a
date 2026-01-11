/**
 * Çiftçi Parça - Satış Alanı JavaScript (sales-area.html)
 */

let currentUser = null;
let userProducts = [];

document.addEventListener('DOMContentLoaded', async () => {
    await checkAuth();
    if (currentUser) {
        await loadUserProducts();
        setupEventListeners();
    } else {
        window.location.href = 'index.html';
    }
});

async function checkAuth() {
    try {
        const user = await api.checkSession();
        if (user) {
            currentUser = user;
            document.getElementById('userName').textContent = user.name;
        } else {
            window.location.href = 'index.html';
        }
    } catch (error) {
        window.location.href = 'index.html';
    }
}

function setupEventListeners() {
    // Ürün ekleme formu
    const addProductForm = document.getElementById('addProductForm');
    if (addProductForm) {
        addProductForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            await handleAddProduct();
        });
    }

    // Ürün düzenleme modalı
    const editModal = document.getElementById('editProductModal');
    const closeBtns = document.querySelectorAll('.close-modal');

    closeBtns.forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.target.closest('.modal').style.display = 'none';
        });
    });

    // Resim yükleme
    const imageInput = document.getElementById('productImage');
    if (imageInput) {
        imageInput.addEventListener('change', handleImageUpload);
    }

    const editImageInput = document.getElementById('editProductImage');
    if (editImageInput) {
        editImageInput.addEventListener('change', handleEditImageUpload);
    }
}

async function handleImageUpload(e) {
    const file = e.target.files[0];
    if (!file) return;

    try {
        showMessage('Resim yükleniyor...', 'info');
        const result = await api.uploadImage(file);
        document.getElementById('productImageUrl').value = result.image_url;
        showMessage('Resim yüklendi!', 'success');
    } catch (error) {
        showMessage(error.message, 'error');
    }
}

async function handleEditImageUpload(e) {
    const file = e.target.files[0];
    if (!file) return;

    try {
        showMessage('Resim yükleniyor...', 'info');
        const result = await api.uploadImage(file);
        document.getElementById('editProductImageUrl').value = result.image_url;
        showMessage('Resim yüklendi!', 'success');
    } catch (error) {
        showMessage(error.message, 'error');
    }
}

async function handleAddProduct() {
    const name = document.getElementById('productName').value;
    const category = document.getElementById('productCategory').value;
    const price = parseFloat(document.getElementById('productPrice').value);
    const description = document.getElementById('productDescription').value;
    const imageUrl = document.getElementById('productImageUrl').value;
    const emoji = document.getElementById('productEmoji').value;

    if (!name || !category || !price || price <= 0) {
        showMessage('Lütfen tüm zorunlu alanları doldurun', 'error');
        return;
    }

    try {
        const productData = {
            name,
            category,
            price,
            description,
            image_url: imageUrl,
            emoji: emoji || null,
            is_image: imageUrl ? 1 : 0,
            user_id: currentUser.id
        };

        await api.addProduct(productData);
        showMessage('Ürün eklendi! Onay bekliyor.', 'success');
        
        // Formu temizle
        document.getElementById('addProductForm').reset();
        document.getElementById('productImageUrl').value = '';
        
        await loadUserProducts();
    } catch (error) {
        showMessage(error.message, 'error');
    }
}

async function loadUserProducts() {
    try {
        const result = await api.getProducts({
            user_id: currentUser.id
        });
        userProducts = result.products;
        displayProducts(userProducts);
    } catch (error) {
        console.error('Load products error:', error);
        showMessage('Ürünler yüklenemedi', 'error');
    }
}

function displayProducts(products) {
    const container = document.getElementById('userProductsList');
    if (!container) return;

    if (products.length === 0) {
        container.innerHTML = '<p class="no-products">Henüz ürün eklemediniz.</p>';
        return;
    }

    container.innerHTML = products.map(product => `
        <div class="product-card">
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
                <p class="product-status">
                    Durum: 
                    ${product.status === 'approved' 
                        ? '<span class="badge badge-success">Onaylandı</span>'
                        : product.status === 'pending'
                        ? '<span class="badge badge-warning">Onay Bekliyor</span>'
                        : '<span class="badge badge-danger">Reddedildi</span>'
                    }
                </p>
                <div class="product-actions">
                    <button class="btn btn-primary" onclick="editProduct(${product.id})">Düzenle</button>
                    <button class="btn btn-danger" onclick="deleteProduct(${product.id})">Sil</button>
                </div>
            </div>
        </div>
    `).join('');
}

async function editProduct(productId) {
    const product = userProducts.find(p => p.id === productId);
    if (!product) return;

    // Modal'ı doldur
    document.getElementById('editProductId').value = product.id;
    document.getElementById('editProductName').value = product.name;
    document.getElementById('editProductCategory').value = product.category;
    document.getElementById('editProductPrice').value = product.price;
    document.getElementById('editProductDescription').value = product.description || '';
    document.getElementById('editProductImageUrl').value = product.image_url || '';
    document.getElementById('editProductEmoji').value = product.emoji || '';

    // Modal'ı göster
    document.getElementById('editProductModal').style.display = 'block';

    // Form submit
    const editForm = document.getElementById('editProductForm');
    editForm.onsubmit = async (e) => {
        e.preventDefault();
        await handleUpdateProduct(productId);
    };
}

async function handleUpdateProduct(productId) {
    const name = document.getElementById('editProductName').value;
    const category = document.getElementById('editProductCategory').value;
    const price = parseFloat(document.getElementById('editProductPrice').value);
    const description = document.getElementById('editProductDescription').value;
    const imageUrl = document.getElementById('editProductImageUrl').value;
    const emoji = document.getElementById('editProductEmoji').value;

    if (!name || !category || !price || price <= 0) {
        showMessage('Lütfen tüm zorunlu alanları doldurun', 'error');
        return;
    }

    try {
        const productData = {
            name,
            category,
            price,
            description,
            image_url: imageUrl,
            emoji: emoji || null,
            is_image: imageUrl ? 1 : 0
        };

        await api.updateProduct(productId, productData);
        showMessage('Ürün güncellendi!', 'success');
        
        document.getElementById('editProductModal').style.display = 'none';
        await loadUserProducts();
    } catch (error) {
        showMessage(error.message, 'error');
    }
}

async function deleteProduct(productId) {
    if (!confirm('Bu ürünü silmek istediğinize emin misiniz?')) {
        return;
    }

    try {
        await api.deleteProduct(productId);
        showMessage('Ürün silindi', 'success');
        await loadUserProducts();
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
window.editProduct = editProduct;
window.deleteProduct = deleteProduct;
