

  
 // Auto-slide for testimonials
let testimonialIndex = 0;
const testimonials = document.querySelectorAll('.testimonial-card');

function rotateTestimonials() {
  testimonials.forEach((card, index) => {
    card.classList.remove('active');
    if (index === testimonialIndex) {
      card.classList.add('active');
    }
  });
  testimonialIndex = (testimonialIndex + 1) % testimonials.length;
}

setInterval(rotateTestimonials, 3000);

// WHY CHOOSE MADEIT slider
let whyIndex = 0;
const whyCards = document.querySelectorAll('#whySlider .why-card');

function rotateWhyCards() {
  whyCards.forEach((card, index) => {
    card.classList.remove('active');
    if (index === whyIndex) {
      card.classList.add('active');
    }
  });
  whyIndex = (whyIndex + 1) % whyCards.length;
}

setInterval(rotateWhyCards, 3000); // Independent timer

document.addEventListener("DOMContentLoaded", function () {
    const hamburger = document.getElementById("hamburger");
    const navMenu = document.getElementById("nav-menu");
  
    hamburger.addEventListener("click", () => {
      navMenu.classList.toggle("active");
    });
  });
  

// /madeit/assets/js/main.js
document.addEventListener('DOMContentLoaded', () => {
  // expose for inline HTML buttons if needed
  window.fillEditForm = (id, categoryId, name, price) => {
    const $ = (sel) => document.querySelector(sel);
    $('#form-action').value = 'update';
    $('#product_id').value = id;
    $('#name').value = name;
    $('#price').value = price;
    $('#category_id').value = categoryId;
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const resetBtn = document.getElementById('form-reset');
  if (resetBtn) {
    resetBtn.addEventListener('click', () => {
      const $ = (sel) => document.querySelector(sel);
      $('#form-action').value = 'create';
      $('#product_id').value = '';
      $('#name').value = '';
      $('#price').value = '';
      $('#category_id').value = '';
      const stock = document.querySelector('[name="stock"]');
      if (stock) stock.value = '0';
      const desc = document.getElementById('description');
      if (desc) desc.value = '';
      const mainImg = document.querySelector('[name="image"]');
      if (mainImg) mainImg.value = '';
      const extra = document.querySelector('[name="images[]"]');
      if (extra) extra.value = '';
    });
  }
});



  // Switch form to UPDATE + prefill
  function fillEditForm(id, categoryId, name, price, stock){
    document.getElementById('form-action').value = 'update';
    document.getElementById('product_id').value  = id;
    document.getElementById('name').value        = name || '';
    document.getElementById('price').value       = price || '';
    document.getElementById('category_id').value = categoryId || '';
    if (document.getElementById('stock')) {
      document.getElementById('stock').value     = (typeof stock !== 'undefined') ? stock : 0;
    }
    // optional: focus the first field
    document.getElementById('name').focus();
    // smooth scroll to form
    document.querySelector('.admin-form').scrollIntoView({behavior:'smooth', block:'start'});
  }

  // Reset form back to CREATE
  document.getElementById('form-reset')?.addEventListener('click', function(){
    document.getElementById('form-action').value = 'create';
    document.getElementById('product_id').value  = '';
    document.getElementById('name').value        = '';
    document.getElementById('price').value       = '';
    if (document.getElementById('stock')) document.getElementById('stock').value = 0;
    document.getElementById('category_id').value = '';
    document.getElementById('description').value = '';
    // also clear any chosen files (browsers don't allow setting value=''; recreate inputs)
    const img = document.querySelector('input[name="image"]');
    if (img) { const clone = img.cloneNode(); img.parentNode.replaceChild(clone, img); }
    const imgs = document.querySelector('input[name="images[]"]');
    if (imgs) { const clone2 = imgs.cloneNode(); imgs.parentNode.replaceChild(clone2, imgs); }
    document.getElementById('name').focus();
  });


  // ===== Newsletter Modal Logic =====
(function () {
  const MODAL_ID = "nl-modal";
  const STORAGE_KEY = "madeit_nl_dismissed_at";
  const SUPPRESS_DAYS = 14;

  const modal = document.getElementById(MODAL_ID);
  if (!modal) return;

  const panel = modal.querySelector(".nl-modal__panel");
  const closeEls = modal.querySelectorAll("[data-nl-close]");
  const form = document.getElementById("nl-form");
  const msg = document.getElementById("nl-message");

  function daysSince(ts) {
    const diff = Date.now() - ts;
    return diff / (1000 * 60 * 60 * 24);
  }
  function dismissedRecently() {
    try {
      const t = Number(localStorage.getItem(STORAGE_KEY) || 0);
      return t && daysSince(t) < SUPPRESS_DAYS;
    } catch { return false; }
  }
  function openModal() {
    if (dismissedRecently()) return;
    modal.classList.add("is-open");
    modal.setAttribute("aria-hidden", "false");
    document.body.style.overflow = "hidden";
  }
  function closeModal() {
    modal.classList.remove("is-open");
    modal.setAttribute("aria-hidden", "true");
    document.body.style.overflow = "";
    try { localStorage.setItem(STORAGE_KEY, String(Date.now())); } catch {}
  }

  // Open after slight delay and also on exit intent
  let opened = false;
  function scheduleOpen() {
    if (opened) return;
    opened = true;
    setTimeout(openModal, 2500); // open after 2.5s
  }
  // Exit intent (desktop)
  document.addEventListener("mouseleave", (e) => {
    if (e.clientY <= 0 && !opened && !dismissedRecently()) scheduleOpen();
  });
  // Time delay (fallback)
  setTimeout(scheduleOpen, 8000);

  // Click to close
  closeEls.forEach(el => el.addEventListener("click", closeModal));
  modal.addEventListener("click", (e) => {
    if (e.target.classList.contains("nl-modal__backdrop")) closeModal();
  });
  // ESC to close
  document.addEventListener("keydown", (e) => { if (e.key === "Escape" && modal.classList.contains("is-open")) closeModal(); });

  // Submit (AJAX)
  if (form) {
    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      msg.textContent = "";
      const data = new FormData(form);
      const btn = form.querySelector("button[type=submit]");
      btn.disabled = true;

      try {
        const res = await fetch("/madeit/api/subscribe.php", { method: "POST", body: data });
        const json = await res.json().catch(() => ({}));
        if (res.ok && json.success) {
          msg.textContent = "You're in! Check your inbox 🎉";
          form.reset();
          setTimeout(closeModal, 1200);
        } else {
          msg.textContent = json.message || "Oops, something went wrong. Please try again.";
        }
      } catch {
        msg.textContent = "Network error. Please try again.";
      } finally {
        btn.disabled = false;
      }
    });
  }
})();

// ===== Reviews slider (4s interval, manual arrows) =====
// ===== Horizontal Reviews slider =====
$(function(){
  const $slider = $('#reviewsSlider');
  if ($slider.length && typeof $slider.slick === 'function') {
    $slider.slick({
      slidesToShow: 3,
      slidesToScroll: 1,
      autoplay: true,
      autoplaySpeed: 4000,   // 4 sec
      speed: 350,
      arrows: true,
      dots: false,
      infinite: true,
      adaptiveHeight: false,
      responsive: [
        { breakpoint: 1200, settings: { slidesToShow: 2 } },
        { breakpoint: 640,  settings: { slidesToShow: 1 } }
      ]
    });
  } else {
    console.warn('Slick missing or #reviewsSlider not found.');
  }
});

$(function(){
  const $slider = $('#reviewsSlider');
  if ($slider.length) {
    $slider.slick({
      slidesToShow: 3,
      autoplay: true,
      autoplaySpeed: 4000,
      arrows: true,
      responsive: [
        { breakpoint: 1200, settings: { slidesToShow: 2 } },
        { breakpoint: 768, settings: { slidesToShow: 1 } }
      ]
    });
  }
});
