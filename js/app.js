// تفاعلات بسيطة للمتجر
document.addEventListener('DOMContentLoaded', function () {
  // تحديث عداد السلة بعد الإضافة من صفحة المنتج
  var addForm = document.querySelector('.add-form');
  if (addForm) {
    addForm.addEventListener('submit', function () {
      var btn = addForm.querySelector('button');
      if (btn) { btn.disabled = true; btn.textContent = 'جاري الإضافة...'; }
    });
  }
  // منع إرسال الكمية صفر أو أقل
  document.querySelectorAll('input[name=qty]').forEach(function (inp) {
    inp.addEventListener('change', function () {
      if (parseInt(inp.value || '0', 10) < 0) inp.value = 0;
    });
  });
});
