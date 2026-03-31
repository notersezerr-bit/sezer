$(document).ready(function() {
    // Yapışkan Menü
    var nav = $('.main-nav');
    var navOffset = nav.offset().top;

    $(window).scroll(function() {
        if ($(window).scrollTop() > navOffset) {
            nav.addClass('sticky');
            $('body').css('padding-top', nav.outerHeight());
        } else {
            nav.removeClass('sticky');
            $('body').css('padding-top', 0);
        }
    });

    // Yukarı Çık Butonu
    var scrollButton = $('.scroll-to-top');
    
    $(window).scroll(function() {
        if ($(this).scrollTop() > 300) {
            scrollButton.addClass('visible');
        } else {
            scrollButton.removeClass('visible');
        }
    });

    scrollButton.click(function() {
        $('html, body').animate({
            scrollTop: 0
        }, 800);
        return false;
    });

    // Mobil Menü için Dropdown
    $('.nav-link').click(function(e) {
        if ($(window).width() < 768) {
            e.preventDefault();
            $(this).next('.dropdown-menu').slideToggle();
        }
    });

    // Ürün Kartları Hover Efekti
    $('.product-card').hover(
        function() {
            $(this).addClass('shadow-lg');
        },
        function() {
            $(this).removeClass('shadow-lg');
        }
    );

    // Newsletter Form Submit
    $('.newsletter-form').submit(function(e) {
        e.preventDefault();
        // Newsletter kayıt işlemleri buraya eklenecek
    });

    // Mobil Menü
    var mobileMenu = $('.mobile-menu');
    var menuOverlay = $('<div class="menu-overlay"></div>');
    $('body').append(menuOverlay);

    $('.navbar-toggler').click(function() {
        mobileMenu.addClass('active');
        menuOverlay.addClass('active');
        $('body').css('overflow', 'hidden');
    });

    $('.mobile-menu-close, .menu-overlay').click(function() {
        mobileMenu.removeClass('active');
        menuOverlay.removeClass('active');
        $('body').css('overflow', '');
    });

    $('.mobile-nav-link').click(function(e) {
        var submenu = $(this).siblings('.mobile-submenu');
        if (submenu.length) {
            e.preventDefault();
            $(this).parent().toggleClass('active');
            submenu.slideToggle(300);
        }
    });

    // Responsive kontrolleri
    $(window).resize(function() {
        if ($(window).width() > 767) {
            mobileMenu.removeClass('active');
            menuOverlay.removeClass('active');
            $('body').css('overflow', '');
        }
    });
}); 

// Mobil menü işlemleri
document.addEventListener('DOMContentLoaded', function() {
    const mobileMenuBtn = document.querySelector('.navbar-toggler');
    const mobileMenu = document.querySelector('.mobile-menu');
    const mobileMenuClose = document.querySelector('.mobile-menu-close');
    const mobileNavItems = document.querySelectorAll('.mobile-nav-item');

    if (mobileMenuBtn) {
        mobileMenuBtn.addEventListener('click', function() {
            mobileMenu.classList.add('active');
        });
    }

    if (mobileMenuClose) {
        mobileMenuClose.addEventListener('click', function() {
            mobileMenu.classList.remove('active');
        });
    }

    mobileNavItems.forEach(item => {
        item.addEventListener('click', function() {
            this.classList.toggle('active');
        });
    });
});

// Scroll to top button
window.addEventListener('scroll', function() {
    const scrollTopBtn = document.querySelector('.scroll-to-top');
    if (window.pageYOffset > 300) {
        scrollTopBtn.classList.add('active');
    } else {
        scrollTopBtn.classList.remove('active');
    }
});

document.querySelector('.scroll-to-top').addEventListener('click', function() {
    window.scrollTo({
        top: 0,
        behavior: 'smooth'
    });
});

// Ürün detay sayfası işlemleri
if (document.querySelector('.product-gallery')) {
    // Ürün Galerisi için Swiper yapılandırması
    if (document.querySelector('.product-gallery-thumbs')) {
        const productThumbs = new Swiper('.product-gallery-thumbs', {
            spaceBetween: 10,
            slidesPerView: 4,
            watchSlidesProgress: true,
            initialSlide: 0 // Ana resim ilk sırada olacak
        });

        const productSwiper = new Swiper('.product-gallery', {
            spaceBetween: 10,
            navigation: {
                nextEl: '.swiper-button-next',
                prevEl: '.swiper-button-prev',
            },
            pagination: {
                el: '.swiper-pagination',
                clickable: true
            },
            thumbs: {
                swiper: productThumbs,
                autoScrollOffset: 1
            }
        });
    } else {
        // Sadece ana resim varsa
        const productSwiper = new Swiper('.product-gallery', {
            spaceBetween: 10,
            navigation: {
                nextEl: '.swiper-button-next',
                prevEl: '.swiper-button-prev',
            },
            pagination: {
                el: '.swiper-pagination',
                clickable: true
            }
        });
    }

    // Teslimat bölgesi seçimi
    const regionSelect = document.querySelector('.delivery-region-select');
    const deliveryOptions = document.querySelector('.delivery-options');

    if (regionSelect) {
        regionSelect.addEventListener('change', function() {
            if (this.value) {
                deliveryOptions.style.display = 'block';
                initializeDatePicker();
            } else {
                deliveryOptions.style.display = 'none';
            }
        });
    }

    // Teslimat tarihi seçici
    function initializeDatePicker() {
        flatpickr('.delivery-date-picker', {
            locale: 'tr',
            dateFormat: 'd.m.Y',
            minDate: 'today',
            maxDate: new Date().fp_incr(30), // 30 gün sonrasına kadar seçilebilir
            disable: [
                function(date) {
                    // Pazar günlerini devre dışı bırak
                    return date.getDay() === 0;
                }
            ],
            onChange: function(selectedDates, dateStr) {
                updateDeliveryOptions(selectedDates[0]);
            }
        });
    }
}

// Teslimat seçeneklerini güncelle
function updateDeliveryOptions(selectedDate) {
    const timeSelect = document.querySelector('.delivery-time-picker');
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    selectedDate.setHours(0, 0, 0, 0);

    // Eğer bugün seçildiyse ve saat 15:00'dan sonraysa
    if (selectedDate.getTime() === today.getTime() && new Date().getHours() >= 15) {
        // Geçmiş saatleri devre dışı bırak
        Array.from(timeSelect.options).forEach(option => {
            const timeRange = option.value.split('-');
            if (timeRange[0] && parseInt(timeRange[0]) <= new Date().getHours()) {
                option.disabled = true;
            }
        });
    } else {
        // Tüm saatleri aktif yap
        Array.from(timeSelect.options).forEach(option => {
            option.disabled = false;
        });
    }
}

// Üye Menüsü Smooth Scroll
document.addEventListener('DOMContentLoaded', function() {
    const menuLinks = document.querySelectorAll('.nav-pills .nav-link');
    
    menuLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            
            // Tüm linklerin active sınıfını kaldır
            menuLinks.forEach(l => l.classList.remove('active'));
            // Tıklanan linke active sınıfı ekle
            this.classList.add('active');
            
            const targetId = this.getAttribute('href').substring(1);
            const targetElement = document.getElementById(targetId);
            
            if (targetElement) {
                window.scrollTo({
                    top: targetElement.offsetTop - 100, // Header yüksekliği için offset
                    behavior: 'smooth'
                });
            }
        });
    });
}); 