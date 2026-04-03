// 排課管理頁面的 JavaScript 功能

$(document).ready(function() {
    // 初始化課程下拉選單
    function initializeCourseDropdown() {
        $.ajax({
            url: 'get_course_details.php',
            type: 'GET',
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    // 隱藏已排課的課程選項
                    if (response.scheduled_courses && response.scheduled_courses.length > 0) {
                        response.scheduled_courses.forEach(function(courseId) {
                            $(`#course_id option[value="${courseId}"]`).remove();
                        });
                    }
                    
                    // 標記剩餘課程為未選取狀態
                    if (response.all_courses && response.all_courses.length > 0) {
                        response.all_courses.forEach(function(course) {
                            if (!response.scheduled_courses || 
                                !response.scheduled_courses.includes(course.cour_id.toString())) {
                                $(`#course_id option[value="${course.cour_id}"]`).addClass('unselected-course');
                            }
                        });
                    }
                }
            },
            error: function(xhr, status, error) {
                console.error('初始化課程下拉選單失敗:', error);
            }
        });
    }

    // 初始化 Select2
    $('#course_id').select2({
        theme: 'bootstrap-5',
        width: '100%',
        templateResult: formatCourseOption,
        templateSelection: formatCourseSelection
    });

    // 初始化下拉選單
    initializeCourseDropdown();

    // 格式化課程選項（顯示紅點）
    function formatCourseOption(course) {
        if (!course.id) return course.text;
        
        var $element = $(course.element);
        var isUnselected = $element.hasClass('unselected-course');
        var $option = $(
            '<span>' + course.text + 
            (isUnselected ? '<span class="unselected-dot"> •</span>' : '') + 
            '</span>'
        );
        
        return $option;
    }

    // 格式化已選課程（不顯示紅點）
    function formatCourseSelection(course) {
        if (!course.id) return course.text;
        return course.text;
    }

    // 當課程選擇變更時
    // 當課程選擇變更時
$('#course_id').change(function() {
    const courseId = $(this).val();
    
    if (courseId) {
        $.ajax({
            url: 'get_course_details.php',
            type: 'GET',
            data: { id: courseId },
            dataType: 'json',
            success: function(response) {
                if (response.success && response.course) {
                    const course = response.course;
                    
                    // 更新教室顯示
                    if (course.place_id) {
                        // 獲取教室名稱
                        $.ajax({
                            url: 'get_place_name.php',
                            type: 'GET',
                            data: { id: course.place_id },
                            success: function(placeName) {
                                $('#classroom_display').text(placeName);
                                $('#classroom').val(course.place_id);
                            }
                        });
                    }
                    
                    // 更新星期顯示
                    if (course.week) {
                        const days = {
                            '1': '星期一',
                            '2': '星期二',
                            '3': '星期三',
                            '4': '星期四',
                            '5': '星期五',
                            '6': '星期六',
                            '7': '星期日'
                        };
                        const firstDay = course.week.split(',')[0];
                        $('#day_of_week_display').text(days[firstDay]);
                        $('#day_of_week').val(firstDay);
                    }
                    
                    // 更新時間顯示
                    if (course.start_time) {
                        $('#start_time_display').text(course.start_time.substring(0, 5));
                        $('#start_time').val(course.start_time.substring(0, 5));
                    }
                    if (course.end_time) {
                        $('#end_time_display').text(course.end_time.substring(0, 5));
                        $('#end_time').val(course.end_time.substring(0, 5));
                    }
                }
            },
            error: function(xhr, status, error) {
                console.error('獲取課程詳細資訊失敗:', error);
            }
        });
    } else {
        // 清空顯示
        $('#classroom_display');
        $('#day_of_week_display');
        $('#start_time_display');
        $('#end_time_display');
        $('#classroom').val('');
        $('#day_of_week').val('');
        $('#start_time').val('');
        $('#end_time').val('');
    }
})
});