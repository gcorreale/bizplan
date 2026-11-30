  </article>
  <script>
    (() => {
      const auto = new URLSearchParams(window.location.search).get('auto') !== '0';
      const closeAfter = () => {
        // Close only when this tab/window was opened for printing.
        try {
          if (window.name === 'bizplan-print') {
            window.close();
          }
        } catch (_) {}
      };
      window.addEventListener('afterprint', closeAfter);
      window.addEventListener('load', () => {
        if (!auto) return;
        window.setTimeout(() => {
          try {
            window.focus();
            window.print();
          } catch (_) {}
        }, 50);
      });
    })();
  </script>
</body>
</html>
