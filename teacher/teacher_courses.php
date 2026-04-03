<!DOCTYPE html>
<html lang="zh-Hant">

<head>
  <meta charset="UTF-8">
  <title>課程問卷</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="teacher_courses.css">

  <link rel="stylesheet" href="common.css">
</head>

<body>
  <?php include 'sidebar.php'; ?>

  <div id="content">
    <?php include 'navbar.php'; ?>
        <h2 class="mt-3">🗒️課程問卷 </h2>

    <form id="survey-form" action="save_survey.php" method="POST">
      <label for="course">課程名稱：</label>
      <select id="course" name="course">
        <!-- 後端載入課程 -->
      </select>

      <div id="questions"></div>

      <button type="button" onclick="addQuestion()">＋ 新增問題</button>

      <br><br>
      <button type="submit">送出問卷</button>
    </form>

    <script>
      let questionCounter = 0;
      const usedQuestionNumbers = new Set();
      const availableQuestionNumbers = [];

      function getNextQuestionNumber() {
        if (availableQuestionNumbers.length > 0) {
          return availableQuestionNumbers.shift(); // 使用最小可用編號
        } else {
          questionCounter++;
          return questionCounter;
        }
      }

      function addQuestion() {
        const qNum = getNextQuestionNumber();
        usedQuestionNumbers.add(qNum);

        const questionsDiv = document.getElementById('questions');

        const block = document.createElement('div');
        block.className = 'question-block';
        block.id = `question_block_${qNum}`;
        block.innerHTML = `
      <label>問題 ${qNum}：</label>
      <input type="text" name="question_${qNum}" required><br>
      <label>選擇類型：</label>
      <select name="type_${qNum}" onchange="renderOptions(this, ${qNum})">
        <option value="0">單選</option>
        <option value="1">多選</option>
        <option value="2">填空</option>
      </select>

      <div id="options_${qNum}">
        <input type="text" name="option_${qNum}_1" placeholder="選項 1">
        <input type="text" name="option_${qNum}_2" placeholder="選項 2">
        <input type="text" value="其他" name="option_${qNum}_other" readonly>
      </div>
      <button type="button" onclick="addOption(${qNum})">＋新增選項</button>
      <button type="button" class="delete-btn" onclick="removeQuestion(${qNum})">✖ 刪除問題</button>
    `;
        questionsDiv.appendChild(block);
      }

      function addOption(qNum) {
        const optionsDiv = document.getElementById(`options_${qNum}`);
        const count = optionsDiv.querySelectorAll('input').length - 1;
        const newInput = document.createElement('input');
        newInput.type = 'text';
        newInput.name = `option_${qNum}_${count + 1}`;
        newInput.placeholder = `選項 ${count + 1}`;

        const otherInput = optionsDiv.querySelector('input[name$="_other"]');
        optionsDiv.insertBefore(newInput, otherInput);
      }


      function removeQuestion(qNum) {
        const block = document.getElementById(`question_block_${qNum}`);
        if (block) {
          block.remove();
          usedQuestionNumbers.delete(qNum);
          availableQuestionNumbers.push(qNum);
          availableQuestionNumbers.sort((a, b) => a - b); // 保證遞補時用最小編號
        }
      }

      function renderOptions(select, qNum) {
        const type = select.value;
        const optionsDiv = document.getElementById(`options_${qNum}`);
        const addBtn = optionsDiv.nextElementSibling;

        if (type === "text") {
          optionsDiv.innerHTML = '<input type="text" value="此為填空題" readonly>';
          if (addBtn) addBtn.style.display = "none";
        } else {
          optionsDiv.innerHTML = `
        <input type="text" name="option_${qNum}_1" placeholder="選項 1">
        <input type="text" name="option_${qNum}_2" placeholder="選項 2">
        <input type="text" value="其他" name="option_${qNum}_other" readonly>
      `;
          if (addBtn) addBtn.style.display = "inline-block";
        }
      }

      // 載入課程名稱
      fetch('get_courses.php')
        .then(res => res.json())
        .then(data => {
          const select = document.getElementById('course');
          data.forEach(course => {
            const option = document.createElement('option');
            option.value = course.cour_name;
            option.textContent = course.cour_name;
            select.appendChild(option);
          });
        });
    </script>
    <?php include 'footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>