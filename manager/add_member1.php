<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>新增會員</title>
    <style>
        form {
            border: 2px solid #555;
            padding: 20px;
            width: 300px;
            margin: 50px auto;
            background-color: #f9f9f9;
            border-radius: 10px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body>

    <form action="add_member1_res.php" method="post">

        學生姓名: <input type="text" name="mem_student_name" required><br><br>

        會員姓名: <input type="text" name="mem_parent_name" required><br><br>

        連絡電話: <input type="text" name="mem_contact_number" required><br><br>

        性別:
        <select name="mem_gender">
            <option value="0">男</option>
            <option value="1">女</option>
			<option value="2">其他</option>
        </select><br><br>

        帳號: <input type="text" name="mem_account_number" required><br><br>

        密碼: <input type="password" name="mem_password" required><br><br>

        狀態:
        <select name="mem_state">
            <option value="0">啟用</option>
            <option value="1">停用</option>
        </select><br><br>

        <input type="submit" value="確認新增">
        <input type="reset" value="取消">
    </form>

</body>
</html>
