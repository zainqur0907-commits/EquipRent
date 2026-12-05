</main>

<footer class="footer">
    <div class="container footer-grid">
        <div class="footer-brand">
            <a href="index.php" class="logo logo-light">
                <span class="logo-mark"><?= icon('logo', 18) ?></span>
                <span>Equip<span class="logo-accent">Rent</span></span>
            </a>
            <p>Pakistan's smart equipment rental marketplace. Rent cameras, laptops, generators and tools from verified owners near you.</p>
        </div>

        <div>
            <h4>Explore</h4>
            <a href="browse.php">Browse equipment</a>
            <a href="browse.php?available=1">Available now</a>
            <a href="index.php#how-it-works">How it works</a>
        </div>

        <div>
            <h4>For owners</h4>
            <a href="register.php?role=owner">List your equipment</a>
            <a href="<?= isset($_SESSION['user_id']) ? 'dashboard.php' : 'login.php' ?>">Owner dashboard</a>
            <a href="index.php#why-equiprent">Why EquipRent</a>
        </div>

        <div>
            <h4>Contact</h4>
            <p class="footer-line"><?= icon('map-pin', 16) ?> Hyderabad, Sindh, Pakistan</p>
            <p class="footer-line"><?= icon('mail', 16) ?> support@equiprent.pk</p>
            <p class="footer-line"><?= icon('clock', 16) ?> Mon–Sat, 9am – 6pm</p>
        </div>
    </div>

    <div class="container footer-bottom">
        <p>&copy; <?= date('Y') ?> EquipRent. Rent smart, not expensive.</p>
        <p>Payments are recorded in-app (cash, bank transfer, JazzCash, Easypaisa).</p>
    </div>
</footer>

<script>
(function () {
    // 1) Mobile menu: open/close when the menu button is clicked
    const toggle = document.getElementById('menuToggle');
    const links  = document.getElementById('navLinks');
    if (toggle && links) {
        toggle.addEventListener('click', function () {
            const open = links.classList.toggle('open');
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }

    // 2) Close the user menu when clicking anywhere outside it (or pressing Esc)
    const userMenu = document.querySelector('.user-menu');
    if (userMenu) {
        document.addEventListener('click', function (e) {
            if (!userMenu.contains(e.target)) userMenu.removeAttribute('open');
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') userMenu.removeAttribute('open');
        });
    }

    // 3) Show a small spinner on the clicked button while a form is being sent.
    //    (We only add a class - we never disable the button, so its name/value is still submitted.)
    document.addEventListener('submit', function (e) {
        if (e.defaultPrevented) return;               // e.g. user pressed "Cancel" in a confirm box
        const btn = e.submitter || e.target.querySelector('[type="submit"]');
        if (btn && e.target.method.toLowerCase() === 'post') btn.classList.add('is-loading');
    });
})();
</script>
</body>
</html>
