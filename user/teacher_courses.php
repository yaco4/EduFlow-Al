<!DOCTYPE html>
<html lang="zh-Hant">

<head>
  <meta charset="UTF-8">
  <title>問卷調查</title>
  <style>
    body {
      font-family: 'Microsoft JhengHei', sans-serif;
      background-color: #f8f9fa;
      padding: 30px;
      color: #333;
    }

    h1 {
      text-align: center;
      color: #007bff;
    }

    form {
      max-width: 700px;
      margin: auto;
      background: #fff;
      padding: 25px 30px;
      border-radius: 8px;
      box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
    }

    label {
      font-weight: bold;
      margin-top: 10px;
      display: inline-block;
    }

    select,
    input[type="text"] {
      width: 100%;
      padding: 8px 10px;
      margin: 8px 0 16px;
      border: 1px solid #ccc;
      border-radius: 5px;
      box-sizing: border-box;
      transition: border-color 0.3s;
    }

    select:focus,
    input[type="text"]:focus {
      border-color: #007bff;
      outline: none;
    }

    .question-block {
      margin-top: 20px;
      border: 1px solid #ddd;
      padding: 15px;
      background-color: #fdfdfd;
      border-radius: 6px;
      position: relative;
    }

    #questions {
      margin-top: 20px;
    }

    button[type="button"] {
      background-color: #28a745;
      color: white;
      padding: 8px 14px;
      border: none;
      border-radius: 4px;
      cursor: pointer;
      margin-top: 10px;
      margin-bottom: 10px;
      font-weight: bold;
    }

    button[type="button"]:hover {
      background-color: #218838;
    }

    .delete-btn {
      background-color: #dc3545;
      margin-left: 10px;
    }

    .delete-btn:hover {
      background-color: #c82333;
    }

    button[type="submit"] {
      background-color: #007bff;
      color: white;
      padding: 10px 18px;
      border: none;
      border-radius: 5px;
      cursor: pointer;
      display: block;
      margin: 20px auto 0;
      font-size: 16px;
    }

    button[type="submit"]:hover {
      background-color: #0056b3;
    }

    input[readonly] {
      background-color: #e9ecef;
      color: #6c757d;
    }
  </style>
</head>

<body>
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

</body>

</html>
