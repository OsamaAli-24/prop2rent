const backToTop = document.querySelector('.back-to-top');
const pageTop = document.querySelector('#top');

if (backToTop && pageTop && 'IntersectionObserver' in window) {
    backToTop.setAttribute('data-floating', '');

    const topObserver = new IntersectionObserver(([header]) => {
        backToTop.toggleAttribute('data-visible', !header.isIntersecting);
    });

    topObserver.observe(pageTop);
}
