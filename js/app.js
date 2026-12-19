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

// إظهار / إخفاء كلمة المرور
document.addEventListener('click', function (e) {
  var el = e.target;
  while (el && el !== document) {
    if (el.className && (' ' + el.className + ' ').indexOf(' pw-toggle ') > -1) break;
    el = el.parentNode;
  }
  if (!el || el === document) return;
  e.preventDefault();
  var wrap = el.parentNode;
  var input = wrap ? wrap.querySelector('input') : null;
  if (!input) return;
  var show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  if (show) el.classList.add('on');
  else el.classList.remove('on');
  el.setAttribute('aria-pressed', show ? 'true' : 'false');
  el.setAttribute('aria-label', show ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور');
  input.focus();
});
