// calendar.js — 2D1N private-resort packages (Packages UI + deposit, LIVE PayPal)

// --- inject CSS for past-day and booked styling + header buttons ---
(function () {
  const style = document.createElement("style");
  style.textContent = `
    .day.past { text-decoration: line-through; color: #aaa; pointer-events: none; }
    .day.booked { background-color: #e74c3c !important; color: #fff !important; border-radius: 6px; opacity: .85; pointer-events: none; }
    .calendar-header { display:flex; justify-content:center; align-items:center; gap:15px; margin-bottom:10px; }
    .calendar-header button { background:none; border:none; font-size:1.5rem; cursor:pointer; color:#003366; }
    .pkg-note { font-size:.92rem; color:#1f4a7f; margin:.25rem 0 .6rem; }
    .pkg-summary { background:#f5f9ff; border:1px solid #e0eefc; padding:.7rem .9rem; border-radius:6px; margin:.6rem 0 .8rem; line-height:1.4; }
    .muted { color:#6b7280; font-size:.9rem; }
    .price { font-weight:600; }
  `;
  document.head.appendChild(style);
})();

/* ---------------------- 2D1N PACKAGES ----------------------
 * code   : stable id sent to server for pricing
 * label  : shown to guest (also saved in bookings.room_type)
 * price  : 2D1N package price in PHP
 * goodFor/max : capacity displayed + validated
 */
const PACKAGES = [
  { code:'PKG_2_VILLA_AMORE_SERENITY',           label:'2 Villa — Amore & Serenity — 2D1N',                     price:14000, goodFor:10, max:12 },
  { code:'PKG_2_KUBO_PAYAPA_SULYAP',             label:'2 Kubo — Payapa & Sulyap — 2D1N',                      price:11500, goodFor:8,  max:10 },
  { code:'PKG_2_KUBO_PAYAPA_HIRAYA',             label:'2 Kubo — Payapa & Hiraya — 2D1N',                      price:15500, goodFor:10, max:15 },
  { code:'PKG_2_KUBO_SULYAP_HIRAYA',             label:'2 Kubo — Sulyap & Hiraya — 2D1N',                      price:15500, goodFor:10, max:15 },
  { code:'PKG_3_KUBO_ALL',                       label:'3 Kubo — Hiraya + Sulyap + Payapa — 2D1N',              price:20000, goodFor:20, max:25 },
  { code:'PKG_SERENITY_PLUS_PAYAPA_OR_SULYAP',   label:'Villa Serenity + Kubo (Payapa or Sulyap) — 2D1N',       price:14000, goodFor:10, max:15 },
  { code:'PKG_SERENITY_PLUS_HIRAYA',             label:'Villa Serenity + Kubo Hiraya — 2D1N',                    price:18500, goodFor:16, max:20 },
  { code:'PKG_2_VILLA_PLUS_PAYAPA_OR_SULYAP',    label:'2 Villa + 1 Kubo (Payapa or Sulyap) — 2D1N',            price:18500, goodFor:16, max:20 },
  { code:'PKG_2_VILLA_2_KUBO_PAYAPA_SULYAP',     label:'2 Villa + 2 Kubo — Payapa & Sulyap — 2D1N',             price:23000, goodFor:17, max:22 },
  { code:'PKG_SERENITY_HIRAYA_PAYAPA',           label:'Villa Serenity + Hiraya + Payapa — 2D1N',               price:24000, goodFor:18, max:25 },
  { code:'PKG_SERENITY_HIRAYA_SULYAP',           label:'Villa Serenity + Hiraya + Sulyap — 2D1N',               price:24000, goodFor:18, max:25 },
  { code:'PKG_2_VILLA_3_KUBO',                   label:'2 Villa + 3 Kubo — 2D1N',                               price:35000, goodFor:30, max:40 },
];

// ---------- DOM hooks ----------
const calendarEl      = document.getElementById("calendar");
const infoBox         = document.getElementById("info-box");
const calendarSection = document.getElementById("calendar-section");
const openBookingsBtn = document.getElementById("open-bookings");
const prevBtn         = document.getElementById("prev-month");
const nextBtn         = document.getElementById("next-month");
const titleEl         = document.getElementById("calendar-title");
const heroSection     = document.getElementById("hero-section");

// ---------- state ----------
const today = new Date();
let currentYear  = today.getFullYear();
let currentMonth = today.getMonth();
// bookedSet contains nights that are reserved (YYYY-MM-DD)
// booking [2025-09-12, 2025-09-14) produces nights 12 and 13
let bookedSet    = new Set();

const monthNames = ["January","February","March","April","May","June","July","August","September","October","November","December"];

// ---------- helpers ----------
function toISO(d) {
  const y = d.getFullYear();
  const m = String(d.getMonth() + 1).padStart(2, "0");
  const day = String(d.getDate()).padStart(2, "0");
  return `${y}-${m}-${day}`;
}
function addDays(dateObj, n) { const d = new Date(dateObj); d.setDate(d.getDate() + n); return d; }
function isNightBooked(dateObj) { return bookedSet.has(toISO(dateObj)); }

// ---------- data fetch ----------
function loadBookedDates(cb) {
  fetch("PHP/get_booked.php")
    .then((r) => r.json())
    .then((data) => {
      bookedSet = new Set((data || []).map((d) => d.slice(0, 10)));
      cb();
    })
    .catch((e) => {
      console.error("Couldn't load bookings", e);
      bookedSet = new Set();
      cb();
    });
}

// ---------- UI nav ----------
openBookingsBtn?.addEventListener("click", (e) => {
  e.preventDefault();
  if (heroSection) heroSection.style.display = "none";
  if (calendarSection) calendarSection.style.display = "block";
  if (calendarSection) window.scrollTo({ top: calendarSection.offsetTop, behavior: "smooth" });
});
prevBtn?.addEventListener("click", () => {
  currentMonth--;
  if (currentMonth < 0) { currentMonth = 11; currentYear--; }
  buildCalendar();
});
nextBtn?.addEventListener("click", () => {
  currentMonth++;
  if (currentMonth > 11) { currentMonth = 0; currentYear++; }
  buildCalendar();
});

// ---------- calendar render ----------
function buildCalendar() {
  calendarEl.innerHTML = "";
  infoBox.innerHTML    = `You selected: <strong>None</strong>`;
  titleEl.textContent  = `${monthNames[currentMonth]} ${currentYear} Reservation`;

  // headers
  ["Sun","Mon","Tue","Wed","Thu","Fri","Sat"].forEach((d) => {
    const hd = document.createElement("div");
    hd.className = "day header";
    hd.textContent = d;
    calendarEl.appendChild(hd);
  });

  const firstDay    = new Date(currentYear, currentMonth, 1).getDay();
  const daysInMonth = new Date(currentYear, currentMonth + 1, 0).getDate();
  const todayFlat   = new Date(today.getFullYear(), today.getMonth(), today.getDate());

  // blanks
  for (let i = 0; i < firstDay; i++) {
    const b = document.createElement("div");
    b.className = "day";
    calendarEl.appendChild(b);
  }

  // days
  for (let d = 1; d <= daysInMonth; d++) {
    const cell = document.createElement("div");
    cell.className = "day";
    cell.textContent = d;

    const thisDate = new Date(currentYear, currentMonth, d);
    if (thisDate < todayFlat) {
      cell.classList.add("past");
    } else {
      if (isNightBooked(thisDate)) {
        cell.classList.add("booked");
      } else {
        cell.addEventListener("click", () => showBookingOption(d));
      }
    }

    calendarEl.appendChild(cell);
  }
}

// ---------- booking form (2D1N) ----------
function showBookingOption(day) {
  const checkinDate = new Date(currentYear, currentMonth, day);
  const checkinISO  = toISO(checkinDate);

  // For 2D1N we need the check-in night and the next night to be free.
  if (isNightBooked(checkinDate)) {
    infoBox.innerHTML = `<p class="muted">Sorry, ${monthNames[currentMonth]} ${day}, ${currentYear} is already reserved.</p>`;
    return;
  }
  const checkoutDate = addDays(checkinDate, 1); // EXCLUSIVE checkout
  const checkoutISO  = toISO(checkoutDate);

  if (isNightBooked(checkoutDate)) {
    infoBox.innerHTML = `<p class="muted">Sorry, a same-day checkout (${checkoutISO}) conflicts with another stay. Please pick a different check-in date.</p>`;
    return;
  }

  // Build select options from PACKAGES
  const pkgOptions = PACKAGES.map(p =>
    `<option value="${p.code}" data-price="${p.price}" data-good="${p.goodFor}" data-max="${p.max}">
      ${p.label} — ₱${p.price.toLocaleString()}
     </option>`
  ).join("");

  infoBox.innerHTML = `
    <h3>Booking for ${monthNames[currentMonth]} ${day}, ${currentYear}</h3>
    <p class="pkg-note"><strong>EXCLUSIVE 2D1N PACKAGES</strong> • Check-in <strong>2:00 PM</strong> • Check-out <strong>11:00 AM</strong> • No entrance fee • Pet-friendly</p>

    <form id="booking-details-form">
      <label>Check-in Date:
        <input type="date" name="checkin" value="${checkinISO}" readonly />
      </label>

      <label>Check-out Date:
        <input type="date" name="checkout" value="${checkoutISO}" readonly />
        <span class="muted">(Fixed 2D1N promo)</span>
      </label>

      <label>Packages:
        <select name="package_code" id="package-select" required>
          <option value="" disabled selected>Select a package</option>
          ${pkgOptions}
        </select>
      </label>

      <label>Number of Guests:
        <input type="number" name="guests" id="guests" min="1" value="1" required />
      </label>

      <div id="pkg-summary" class="pkg-summary" style="display:none;"></div>

      <label>Down-Payment:
        <select name="down_payment" id="down_payment" required>
          <option value="0.5" selected>50%</option>
          <option value="0.75">75%</option>
          <option value="1">100%</option>
        </select>
      </label>

      <label>Payment Method:
        <select name="payment_method" id="payment-method" required>
          <option value="" disabled selected>Select a method</option>
          <option value="paypal">PayPal</option>
          <option value="gcash">GCash</option>
          <option value="creditcard">Credit Card</option>
        </select>
      </label>

      <div id="payment-fields"></div>

      <button type="submit">Submit Booking</button>
    </form>
  `;

  const form        = document.getElementById("booking-details-form");
  const pm          = document.getElementById("payment-method");
  const pf          = document.getElementById("payment-fields");
  const pkgSelect   = document.getElementById("package-select");
  const downSel     = document.getElementById("down_payment");
  const guestsInput = document.getElementById("guests");
  const summaryBox  = document.getElementById("pkg-summary");

  function currentPkg() {
    const code = pkgSelect.value;
    return PACKAGES.find(p => p.code === code) || null;
  }

  function renderSummary() {
    const pkg = currentPkg();
    if (!pkg) { summaryBox.style.display="none"; return; }
    const dpPct = parseFloat(downSel.value || "0.5");
    const deposit = Math.round(pkg.price * dpPct);
    summaryBox.style.display = "block";
    summaryBox.innerHTML = `
      <div><strong>${pkg.label}</strong></div>
      <div>Package price: <span class="price">₱${pkg.price.toLocaleString()}</span></div>
      <div>Guests: good for ${pkg.goodFor}, max ${pkg.max}</div>
      <div>Required down-payment now: <span class="price">₱${deposit.toLocaleString()}</span> (${Math.round(dpPct*100)}%)</div>
      <div class="muted">Check-in 2:00 PM • Check-out 11:00 AM (2D1N)</div>
    `;
  }

  function validateGuests() {
    const pkg = currentPkg();
    if (!pkg) return true;
    const g = parseInt(guestsInput.value || "1", 10);
    if (g > pkg.max) {
      alert(`This package allows up to ${pkg.max} guests. Please reduce guests or choose a larger package.`);
      guestsInput.value = pkg.max;
      return false;
    }
    return true;
  }

  pkgSelect.addEventListener("change", () => { renderSummary(); validateGuests(); });
  downSel.addEventListener("change", renderSummary);
  guestsInput.addEventListener("input", validateGuests);
  renderSummary();

  pm.addEventListener("change", ()=>{
    let html="";
    if(pm.value==="paypal"){
      html=`<p>You will be redirected to PayPal to complete your payment.</p>`;
    } else if(pm.value==="gcash"){
      html=`<label>GCash Number:<input name="gcash_number" required></label>`;
    } else if(pm.value==="creditcard"){
      html=`
        <label>Card #:<input name="cc_number" required></label>
        <label>Expiry:<input name="cc_expiry" required></label>
        <label>CVC:<input name="cc_cvc" required></label>
      `;
    }
    pf.innerHTML=html;
  });

  form.addEventListener("submit", (e) => {
    e.preventDefault();
    if (!validateGuests()) return;

    const fd = new FormData(form);

    // attach user identity if stored in sessionStorage
    const storedEmail    = sessionStorage.getItem("email");
    const storedUsername = sessionStorage.getItem("username");
    const email = storedEmail || storedUsername || "";
    if (!email) {
      alert("You must be logged in to book.");
      return;
    }
    fd.set("email", email);

    // send human label for DB, and stable code for server pricing
    const pkg = currentPkg();
    if (!pkg) { alert("Please select a package."); return; }
    fd.set("room_type", pkg.label);     // for display in bookings table
    fd.set("package_code", pkg.code);   // server uses this to price

    // normalize down payment
    const downPct = parseFloat(fd.get("down_payment") || "0.5");
    fd.set("down_payment", String(downPct));

    if (fd.get("payment_method") === "paypal") {
      // LIVE PayPal: create order on server, then redirect to approval link
      fetch("PHP/create_order.php", { method: "POST", body: fd })
        .then(async (r) => {
          const text = await r.text();
          let data;
          try {
            data = JSON.parse(text);
          } catch (e) {
            // Server did not return JSON at all (PHP fatal error, notice, etc.)
            throw new Error("Server returned non-JSON response:\n" + text);
          }

          if (!r.ok || data.success === false || !data.redirect_url) {
            const msg =
              data.error ||
              data.message ||
              `${r.status} ${r.statusText}` ||
              "Unknown server error";
            throw new Error(msg);
          }

          return data;
        })
        .then((data) => {
          // We have a proper PayPal approval URL
          window.location.href = data.redirect_url;
        })
        .catch((err) => {
          console.error("create_order.php error:", err);
          alert("❌ Failed to start PayPal payment.\n\n" + err.message);
        });
    } else {
      // Non-PayPal methods (GCash / credit card placeholder)
      fetch("PHP/book_date.php", { method: "POST", body: fd })
        .then((r) => r.json())
        .then((json) => {
          alert(json.message);
          if (json.success) {
            loadBookedDates(buildCalendar);
            infoBox.innerHTML = `<p><strong>Thank you!</strong><br/>Your booking is confirmed.</p>`;
          }
        })
        .catch(() => alert("Error submitting booking."));
    }
  });
}

// ---------- boot ----------
loadBookedDates(buildCalendar);

// show name if logged in
const username = sessionStorage.getItem("username");
if (username && document.getElementById("user-name")) {
  document.getElementById("user-name").textContent = username;
}
