<html>
<head>
	<meta charset="UTF-8">
	<title>Form Example</title>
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

	<form action="add_teacher1_res.php" method="post">

		老師姓名 : <input type="text" name="cname" required><br><br>
		
		選擇性別 :
		<input type="radio" name="gender" value="0"> 男
		<input type="radio" name="gender" value="1"> 女
		<input type="radio" name="gender" value="2"> 其他
		<br><br>
		
		連絡電話 : <input type="text" name="phone" required><br><br>
		
		Line ID : <input type="text" name="lineid" required><br><br>
		
		帳號 : <input type="text" name="acc" required><br><br>
		
		密碼 : <input type="password" name="pass" required><br><br>

		狀態 :
		<select name="state">
			<option value="0">啟用</option>
			<option value="1">停用</option>
		</select>
		<br><br>
		
		入職日期 : <input type="date" name="joiningdate" required><br><br>
		
		離職日期 : <input type="date" name="resignationdate" ><br><br>

		<input type="submit" value="OK">
		<input type="reset" value="Cancel">
	</form>

</body>
</html>