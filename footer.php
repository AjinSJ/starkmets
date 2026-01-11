<?php
// starkmets/footer.php
// Main website footer

// Footer will be included after main content
?>
        </div> <!-- Close container -->
    </main>

    <!-- Footer -->
    <footer class="bg-dark text-white pt-5 pb-4">
        <div class="container">
            <div class="row">
                <!-- Company Info -->
                <div class="col-lg-4 col-md-6 mb-4">
                    <h5 class="fw-bold mb-3">
                        <i class="fas fa-bolt me-2"></i><?php echo SITE_NAME; ?>
                    </h5>
                    <p class="text-light">
                        Your trusted partner for premium products, digital solutions, and innovative projects. 
                        Quality guaranteed with every purchase.
                    </p>
                    <div class="social-icons mt-3">
                        <a href="#" class="text-white me-3"><i class="fab fa-facebook-f fa-lg"></i></a>
                        <a href="#" class="text-white me-3"><i class="fab fa-twitter fa-lg"></i></a>
                        <a href="#" class="text-white me-3"><i class="fab fa-instagram fa-lg"></i></a>
                        <a href="#" class="text-white"><i class="fab fa-linkedin-in fa-lg"></i></a>
                    </div>
                </div>

                <!-- Quick Links -->
                <div class="col-lg-2 col-md-6 mb-4">
                    <h5 class="fw-bold mb-3">Quick Links</h5>
                    <ul class="list-unstyled">
                        <li class="mb-2"><a href="index.php" class="text-light text-decoration-none"><i class="fas fa-chevron-right me-2"></i>Home</a></li>
                        <li class="mb-2"><a href="products/physical.php" class="text-light text-decoration-none"><i class="fas fa-chevron-right me-2"></i>Physical Products</a></li>
                        <li class="mb-2"><a href="products/digital.php" class="text-light text-decoration-none"><i class="fas fa-chevron-right me-2"></i>Digital Products</a></li>
                        <li class="mb-2"><a href="products/project.php" class="text-light text-decoration-none"><i class="fas fa-chevron-right me-2"></i>Projects</a></li>
                    </ul>
                </div>

                <!-- Support -->
                <div class="col-lg-3 col-md-6 mb-4">
                    <h5 class="fw-bold mb-3">Support</h5>
                    <ul class="list-unstyled">
                        <li class="mb-2"><a href="#" class="text-light text-decoration-none"><i class="fas fa-chevron-right me-2"></i>Help Center</a></li>
                        <li class="mb-2"><a href="#" class="text-light text-decoration-none"><i class="fas fa-chevron-right me-2"></i>Contact Us</a></li>
                        <li class="mb-2"><a href="#" class="text-light text-decoration-none"><i class="fas fa-chevron-right me-2"></i>Shipping Policy</a></li>
                        <li class="mb-2"><a href="#" class="text-light text-decoration-none"><i class="fas fa-chevron-right me-2"></i>Return Policy</a></li>
                        <li class="mb-2"><a href="#" class="text-light text-decoration-none"><i class="fas fa-chevron-right me-2"></i>Privacy Policy</a></li>
                    </ul>
                </div>

                <!-- Contact Info -->
                <div class="col-lg-3 col-md-6 mb-4">
                    <h5 class="fw-bold mb-3">Contact Us</h5>
                    <ul class="list-unstyled">
                        <li class="mb-3">
                            <i class="fas fa-map-marker-alt me-2"></i>
                            <span class="text-light">123 Business Street, City, Country</span>
                        </li>
                        <li class="mb-3">
                            <i class="fas fa-phone me-2"></i>
                            <span class="text-light">+1 234 567 8900</span>
                        </li>
                        <li class="mb-3">
                            <i class="fas fa-envelope me-2"></i>
                            <a href="mailto:support@starkmets.com" class="text-light text-decoration-none">support@starkmets.com</a>
                        </li>
                        <li>
                            <i class="fas fa-clock me-2"></i>
                            <span class="text-light">Mon - Fri: 9:00 - 18:00</span>
                        </li>
                    </ul>
                </div>
            </div>

            <hr class="bg-light">

            <!-- Copyright -->
            <div class="row pt-3">
                <div class="col-md-6">
                    <p class="text-light mb-0">
                        &copy; <?php echo date('Y'); ?> <?php echo SITE_NAME; ?>. All rights reserved.
                    </p>
                </div>
                <div class="col-md-6 text-end">
                    <p class="text-light mb-0">
                        <i class="fas fa-shield-alt me-1"></i> Secure Payments | 
                        <i class="fas fa-truck me-1 ms-2"></i> Free Shipping | 
                        <i class="fas fa-headset me-1 ms-2"></i> 24/7 Support
                    </p>
                </div>
            </div>
        </div>
    </footer>

    <!-- Back to Top -->
    <a href="#" class="btn btn-primary btn-lg back-to-top" id="backToTop">
        <i class="fas fa-chevron-up"></i>
    </a>

    <!-- Bootstrap 5 JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
    
    <!-- Custom JS -->
    <script src="assets/js/script.js"></script>
    
    <!-- Page-specific JS -->
    <?php if (isset($page_js)): ?>
        <?php foreach($page_js as $js): ?>
            <script src="assets/js/<?php echo $js; ?>"></script>
        <?php endforeach; ?>
    <?php endif; ?>

    <!-- Inline Scripts -->
    <script>
        // Back to Top Button
        $(document).ready(function(){
            $(window).scroll(function(){
                if ($(this).scrollTop() > 100) {
                    $('#backToTop').fadeIn();
                } else {
                    $('#backToTop').fadeOut();
                }
            });

            $('#backToTop').click(function(){
                $('html, body').animate({scrollTop: 0}, 800);
                return false;
            });

            // Auto-dismiss alerts after 5 seconds
            setTimeout(function() {
                $('.alert').alert('close');
            }, 5000);
        });
    </script>
</body>
</html>
<?php
// End output buffering and flush
ob_end_flush();
?>