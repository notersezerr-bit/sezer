// Ana DOMContentLoaded event listener
document.addEventListener('DOMContentLoaded', function() {
    const menuBtn = document.getElementById('menu-toggle');
    const sidebar = document.querySelector('.sidebar');
    const main = document.querySelector('.main');
    const overlay = document.querySelector('.overlay');
    const notificationBtn = document.getElementById('notification-toggle');
    const notifications = document.querySelector('.notifications');
    const userBtn = document.getElementById('user-toggle');
    const userMenu = document.querySelector('.user-menu');

    // Sidebar toggle
    if (menuBtn) {
        menuBtn.addEventListener('click', toggleSidebar);
    }
    if (overlay) {
        overlay.addEventListener('click', toggleSidebar);
    }

    function toggleSidebar() {
        if (window.innerWidth <= 768) {
            sidebar?.classList.toggle('active');
            overlay?.classList.toggle('active');
        } else {
            sidebar?.classList.toggle('closed');
            main?.classList.toggle('full');
        }
    }

    // Notification dropdown
    notificationBtn?.addEventListener('click', (e) => {
        e.stopPropagation();
        notifications?.classList.toggle('active');
        userMenu?.classList.remove('active');
    });

    // User menu dropdown
    userBtn?.addEventListener('click', (e) => {
        e.stopPropagation();
        userMenu?.classList.toggle('active');
        notifications?.classList.remove('active');
    });

    // Close dropdowns when clicking outside
    document.addEventListener('click', () => {
        notifications?.classList.remove('active');
        userMenu?.classList.remove('active');
    });

    // Prevent dropdown close when clicking inside
    notifications?.addEventListener('click', (e) => e.stopPropagation());
    userMenu?.addEventListener('click', (e) => e.stopPropagation());

    // Submenu toggle işlemleri
    const submenuToggles = document.querySelectorAll('.submenu-toggle');
    submenuToggles.forEach(toggle => {
        toggle.addEventListener('click', (e) => {
            e.preventDefault();
            const submenu = toggle.nextElementSibling;
            const isExpanded = toggle.getAttribute('aria-expanded') === 'true';
            
            // Diğer tüm submenüleri kapat
            submenuToggles.forEach(otherToggle => {
                if (otherToggle !== toggle) {
                    otherToggle.setAttribute('aria-expanded', 'false');
                    otherToggle.nextElementSibling.classList.remove('show');
                }
            });

            // Tıklanan submenüyü aç/kapat
            toggle.setAttribute('aria-expanded', !isExpanded);
            submenu.classList.toggle('show');
        });
    });

    // Aktif menü öğesini işaretleme
    const currentPage = window.location.pathname.split('/').pop() || 'index.html';
    const menuLinks = document.querySelectorAll('.sidebar a');
    
    menuLinks.forEach(link => {
        const href = link.getAttribute('href');
        if (href === currentPage) {
            link.closest('li')?.classList.add('active');
            // Eğer submenu içindeyse, parent menüyü de aç
            const parentSubmenu = link.closest('.submenu');
            if (parentSubmenu) {
                const parentToggle = parentSubmenu.previousElementSibling;
                parentToggle.setAttribute('aria-expanded', 'true');
                parentSubmenu.classList.add('show');
            }
        }
    });

    // Responsive davranış
    function checkWidth() {
        if (window.innerWidth <= 768) {
            sidebar?.classList.remove('closed');
            sidebar?.classList.remove('active');
            main?.classList.add('full');
            overlay?.classList.remove('active');
        } else {
            sidebar?.classList.remove('active');
            main?.classList.remove('full');
        }
    }

    window.addEventListener('resize', checkWidth);
    checkWidth();

    // Tablo başlıklarına tıklama olayı ekle
    const tableHeaders = document.querySelectorAll('.table th:not(:first-child):not(:last-child)');
    tableHeaders.forEach((th, index) => {
        if (!th.querySelector('.form-check')) {  // Checkbox sütununu hariç tut
            th.style.cursor = 'pointer';
            th.addEventListener('click', () => sortTable(th, index + 1));
        }
    });

    // Toplu işlem fonksiyonları
    function initBulkActions() {
        const bulkActionsContainer = document.querySelector('.bulk-actions');
        const selectAllCheckbox = document.querySelector('.select-all');
        const itemCheckboxes = document.querySelectorAll('.select-item');
        const selectedCountSpan = document.querySelector('.selected-count');
        const bulkActivateBtn = document.querySelector('.bulk-activate');
        const bulkDeactivateBtn = document.querySelector('.bulk-deactivate');
        const bulkDeleteBtn = document.querySelector('.bulk-delete');

        // Seçili ürün sayısını güncelle
        function updateSelectedCount() {
            const selectedCount = document.querySelectorAll('.select-item:checked').length;
            selectedCountSpan.textContent = `${selectedCount} ürün seçildi`;
            bulkActionsContainer.style.display = selectedCount > 0 ? 'block' : 'none';
        }

        // Tümünü seç/kaldır
        selectAllCheckbox?.addEventListener('change', (e) => {
            itemCheckboxes.forEach(checkbox => {
                checkbox.checked = e.target.checked;
            });
            updateSelectedCount();
        });

        // Tekil seçimleri dinle
        itemCheckboxes.forEach(checkbox => {
            checkbox.addEventListener('change', () => {
                const allChecked = Array.from(itemCheckboxes).every(cb => cb.checked);
                const someChecked = Array.from(itemCheckboxes).some(cb => cb.checked);
                
                selectAllCheckbox.checked = allChecked;
                selectAllCheckbox.indeterminate = someChecked && !allChecked;
                
                updateSelectedCount();
            });
        });
    }

    // Fiyat validasyonu
    function initPriceValidation() {
        const priceInputs = document.querySelectorAll('input[type="number"][step="0.01"]');
        
        function validatePrice() {
            const value = this.value;
            if (value && !value.match(/^\d*\.?\d{0,2}$/)) {
                this.value = parseFloat(value).toFixed(2);
            }
        }

        priceInputs.forEach(input => {
            input.addEventListener('blur', validatePrice);
            input.addEventListener('input', validatePrice);
        });
    }

    // Tablo sıralama fonksiyonu
    function sortTable(th, n) {
        const table = th.closest('table');
        const tbody = table.querySelector('tbody');
        const rows = Array.from(tbody.querySelectorAll('tr'));
        const direction = th.classList.contains('asc') ? -1 : 1;

        // Tüm sıralama oklarını kaldır
        table.querySelectorAll('th').forEach(header => {
            header.classList.remove('asc', 'desc');
        });

        // Yeni sıralama yönünü belirt
        th.classList.add(direction === 1 ? 'asc' : 'desc');

        // Sıralama fonksiyonu
        const sortRows = (a, b) => {
            const aValue = a.cells[n].textContent.trim();
            const bValue = b.cells[n].textContent.trim();

            // Fiyat sütunu için özel sıralama
            if (th.classList.contains('price-column')) {
                const aPrice = parseFloat(aValue.replace(/[^0-9.-]+/g, ''));
                const bPrice = parseFloat(bValue.replace(/[^0-9.-]+/g, ''));
                return direction * (aPrice - bPrice);
            }

            // Tarih sütunu için özel sıralama
            if (th.classList.contains('date-column')) {
                const aDate = new Date(aValue);
                const bDate = new Date(bValue);
                return direction * (aDate - bDate);
            }

            // Sayısal değerler için özel sıralama
            if (!isNaN(aValue) && !isNaN(bValue)) {
                return direction * (parseFloat(aValue) - parseFloat(bValue));
            }

            // Genel string sıralaması
            return direction * aValue.localeCompare(bValue, 'tr');
        };

        // Sıralama yap ve DOM'u güncelle
        rows.sort(sortRows).forEach(row => tbody.appendChild(row));
    }

    // Sipariş detayı gösterme fonksiyonu
    function siparisDetayiniGoster(siparisNo) {
        // AJAX isteği
        fetch(`siparis-detay.php?siparis_no=${siparisNo}`)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Modal içeriğini güncelle
                    const modal = document.getElementById('siparisDetayModal');
                    if (modal) {
                        // Modal içeriğini data ile doldur
                        modal.querySelector('.modal-title').textContent = `Sipariş #${siparisNo}`;
                        // ... Diğer modal içeriği güncelleme işlemleri
                    }
                } else {
                    // Hata durumunda kullanıcıya bilgi ver
                    Swal.fire({
                        icon: 'error',
                        title: 'Hata!',
                        text: data.message || 'Sipariş detayları alınırken bir hata oluştu'
                    });
                }
            })
            .catch(error => {
                console.error('Hata:', error);
                Swal.fire({
                    icon: 'error',
                    title: 'Hata!',
                    text: 'Bir hata oluştu: ' + error.message
                });
            });
    }

    // Fonksiyonları başlat
    initBulkActions();
    initPriceValidation();
});