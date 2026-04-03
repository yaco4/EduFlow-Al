<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>關於我們</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css" rel="stylesheet">
  
  <!-- 連結 CSS 文件 -->
  <link rel="stylesheet" href="style.css">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
</head>

<body>

  <?php include 'navbar.php'; ?>


  <section class="about-section">
    <div class="about-container">
      <!-- 左側標題區 -->
      <div class="about-left">
        <h3>ABOUT US</h3>
        <h1>
          課程啟航，學習無界<br>
          創新教學，開啟未來
        </h1>

        <hr class="underline">
      </div>

      <!-- 右側內容區 -->
      <div class="about-right">
        <p>我們致力於提供高品質的課程與服務，結合理論與實務，滿足不同學習需求。</p>
        <p>透過專業師資與彈性學習方式，讓每位學員都能有效提升能力。</p>
        <p>無論線上或實體，我們都用心打造最佳的學習體驗。</p>

      </div>
    </div>
  </section>

  <section class="testimonial">
    <div class="overlay"></div> <!-- 半透明遮罩 -->
    <div class="testimonial-content">
      <blockquote>
        <span class="quote-mark">“</span>
        我們致力於打造專業且多元的學習平台，讓知識傳遞更簡單、更有效率。
        <span class="quote-mark">”</span>
      </blockquote>
      <p class="author">— 由我們的專業團隊用心打造</p>
    </div>
  </section>

  <section class="image-text-section">
    <div class="image-container">
      <img src="images/about.jpg" alt="示範圖片">
    </div>
    <div class="text-container">
      <h2>Our Story</h2>
      <p>
        我們從一個簡單的想法出發：讓學習變得更容易接近、更有趣，也更有效率。
      </p>
      <p>
        憑藉熱忱與創新，我們打造出一個連結學習者與教育者的平台，讓知識無遠弗屆。
      </p>


    </div>
  </section>

  <button id="backToTop" class="back-to-top">⇡</button>


  <!-- 頁尾 -->
  <?php include 'footer.php'; ?>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    window.cbConfig = {
      chatId: "0b55fe9f-fbe3-4efc-b65d-d0a6abd0a1af"
    };
  </script>
  <script src="https://app.chatbit.co/embed.min.js" defer></script>


  <script src="main.js"></script>

</body>

</html>