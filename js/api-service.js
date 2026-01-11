/**
 * Çiftçi Parça - API Service (JavaScript API Client)
 */

class APIService {
    constructor() {
        this.baseURL = '';
        this.sessionToken = this.getSessionToken();
    }

    getSessionToken() {
        // Cookie'den session token'ı al
        const cookies = document.cookie.split(';');
        for (let cookie of cookies) {
            const [name, value] = cookie.trim().split('=');
            if (name === 'session_token') {
                return decodeURIComponent(value);
            }
        }
        return null;
    }

    setSessionToken(token) {
        this.sessionToken = token;
        // Cookie'ye kaydet (30 gün)
        const expires = new Date();
        expires.setTime(expires.getTime() + (30 * 24 * 60 * 60 * 1000));
        document.cookie = `session_token=${encodeURIComponent(token)};expires=${expires.toUTCString()};path=/`;
    }

    clearSessionToken() {
        this.sessionToken = null;
        document.cookie = 'session_token=;expires=Thu, 01 Jan 1970 00:00:00 UTC;path=/;';
    }

    async request(endpoint, options = {}) {
        const url = `${this.baseURL}${endpoint}`;
        const headers = {
            'Content-Type': 'application/json',
            ...options.headers
        };

        // Session token ekle
        if (this.sessionToken) {
            headers['X-Session-Token'] = this.sessionToken;
        }

        const config = {
            ...options,
            headers
        };

        try {
            const response = await fetch(url, config);
            const data = await response.json();

            if (!response.ok) {
                throw new Error(data.error || 'Bir hata oluştu');
            }

            return data;
        } catch (error) {
            console.error('API Error:', error);
            throw error;
        }
    }

    // Auth API
    async register(name, email, password) {
        const data = await this.request('api/auth.php?action=register', {
            method: 'POST',
            body: JSON.stringify({ name, email, password })
        });
        if (data.session_token) {
            this.setSessionToken(data.session_token);
        }
        return data;
    }

    async login(email, password) {
        const data = await this.request('api/auth.php?action=login', {
            method: 'POST',
            body: JSON.stringify({ email, password })
        });
        if (data.session_token) {
            this.setSessionToken(data.session_token);
        }
        return data;
    }

    async checkSession() {
        if (!this.sessionToken) {
            return null;
        }
        try {
            const data = await this.request('api/auth.php?action=check-session', {
                method: 'POST',
                body: JSON.stringify({ session_token: this.sessionToken })
            });
            return data.user;
        } catch (error) {
            this.clearSessionToken();
            return null;
        }
    }

    async logout() {
        if (this.sessionToken) {
            try {
                await this.request('api/auth.php?action=logout', {
                    method: 'POST',
                    body: JSON.stringify({ session_token: this.sessionToken })
                });
            } catch (error) {
                // Hata olsa bile token'ı temizle
            }
        }
        this.clearSessionToken();
    }

    async updateProfile(name, email, phone) {
        return await this.request('api/auth.php?action=update-profile', {
            method: 'POST',
            body: JSON.stringify({ name, email, phone })
        });
    }

    async changePassword(oldPassword, newPassword) {
        return await this.request('api/auth.php?action=change-password', {
            method: 'POST',
            body: JSON.stringify({ old_password: oldPassword, new_password: newPassword })
        });
    }

    // Products API
    async getProducts(filters = {}) {
        const params = new URLSearchParams(filters);
        return await this.request(`api/products.php?${params}`);
    }

    async getProduct(id) {
        return await this.request(`api/products.php?id=${id}`);
    }

    async addProduct(productData) {
        return await this.request('api/products.php', {
            method: 'POST',
            body: JSON.stringify(productData)
        });
    }

    async updateProduct(id, productData) {
        return await this.request('api/products.php', {
            method: 'PUT',
            body: JSON.stringify({ id, ...productData })
        });
    }

    async deleteProduct(id) {
        return await this.request('api/products.php', {
            method: 'DELETE',
            body: JSON.stringify({ id })
        });
    }

    // Cart API
    async getCart(userId) {
        return await this.request(`api/cart.php?user_id=${userId}`);
    }

    async addToCart(userId, productId, quantity = 1) {
        return await this.request('api/cart.php', {
            method: 'POST',
            body: JSON.stringify({ user_id: userId, product_id: productId, quantity })
        });
    }

    async updateCartItem(id, quantity) {
        return await this.request('api/cart.php', {
            method: 'PUT',
            body: JSON.stringify({ id, quantity })
        });
    }

    async removeFromCart(id) {
        return await this.request('api/cart.php', {
            method: 'DELETE',
            body: JSON.stringify({ id })
        });
    }

    async clearCart(userId) {
        return await this.request('api/cart.php', {
            method: 'DELETE',
            body: JSON.stringify({ user_id: userId })
        });
    }

    // Orders API
    async getOrders(userId) {
        return await this.request(`api/orders.php?user_id=${userId}`);
    }

    async getOrder(orderId) {
        return await this.request(`api/orders.php?order_id=${orderId}`);
    }

    async createOrder(userId, items) {
        return await this.request('api/orders.php', {
            method: 'POST',
            body: JSON.stringify({ user_id: userId, items })
        });
    }

    async updateOrderStatus(orderId, status) {
        return await this.request('api/orders.php', {
            method: 'PUT',
            body: JSON.stringify({ order_id: orderId, status })
        });
    }

    // Address API
    async getAddresses(userId) {
        return await this.request(`api/address.php?user_id=${userId}`);
    }

    async addAddress(addressData) {
        return await this.request('api/address.php', {
            method: 'POST',
            body: JSON.stringify(addressData)
        });
    }

    async updateAddress(id, addressData) {
        return await this.request('api/address.php', {
            method: 'PUT',
            body: JSON.stringify({ id, ...addressData })
        });
    }

    async deleteAddress(id) {
        return await this.request('api/address.php', {
            method: 'DELETE',
            body: JSON.stringify({ id })
        });
    }

    // Admin API
    async adminLogin(email, password) {
        const data = await this.request('api/admin.php?action=login', {
            method: 'POST',
            body: JSON.stringify({ email, password })
        });
        if (data.session_token) {
            this.setSessionToken(data.session_token);
        }
        return data;
    }

    async checkAdminSession() {
        if (!this.sessionToken) {
            return null;
        }
        try {
            const data = await this.request('api/admin.php?action=check-session', {
                method: 'POST',
                body: JSON.stringify({ session_token: this.sessionToken })
            });
            return data.admin;
        } catch (error) {
            return null;
        }
    }

    async adminLogout() {
        if (this.sessionToken) {
            try {
                await this.request('api/admin.php?action=logout', {
                    method: 'POST',
                    body: JSON.stringify({ session_token: this.sessionToken })
                });
            } catch (error) {
                // Hata olsa bile token'ı temizle
            }
        }
        this.clearSessionToken();
    }

    async getAdminStats() {
        return await this.request('api/admin.php?action=stats');
    }

    async getAdminUsers() {
        return await this.request('api/admin.php?action=users');
    }

    async getAdminOrders() {
        return await this.request('api/admin.php?action=orders');
    }

    async getPendingProducts() {
        return await this.request('api/admin.php?action=pending-products');
    }

    async approveProduct(productId) {
        return await this.request('api/admin.php?action=approve-product', {
            method: 'POST',
            body: JSON.stringify({ product_id: productId })
        });
    }

    async rejectProduct(productId) {
        return await this.request('api/admin.php?action=reject-product', {
            method: 'POST',
            body: JSON.stringify({ product_id: productId })
        });
    }

    async banUser(userId) {
        return await this.request('api/admin.php?action=ban-user', {
            method: 'POST',
            body: JSON.stringify({ user_id: userId })
        });
    }

    async unbanUser(userId) {
        return await this.request('api/admin.php?action=unban-user', {
            method: 'POST',
            body: JSON.stringify({ user_id: userId })
        });
    }

    async deleteUser(userId) {
        return await this.request('api/admin.php?action=delete-user', {
            method: 'POST',
            body: JSON.stringify({ user_id: userId })
        });
    }

    // Upload API
    async uploadImage(file) {
        const formData = new FormData();
        formData.append('image', file);

        const headers = {};
        if (this.sessionToken) {
            headers['X-Session-Token'] = this.sessionToken;
        }

        const response = await fetch('upload.php', {
            method: 'POST',
            headers,
            body: formData
        });

        const data = await response.json();

        if (!response.ok) {
            throw new Error(data.error || 'Resim yüklenemedi');
        }

        return data;
    }
}

// Global instance
const api = new APIService();
