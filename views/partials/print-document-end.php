  </article>
  <script>
    window.addEventListener('load', () => {
      const auto = new URLSearchParams(window.location.search).get('auto') !== '0';
      if (auto) {
        window.print();
      }
    });
  </script>
</body>
</html>
