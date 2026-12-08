/* 登录页交互：只使用内联错误提示，不调用 alert/confirm/prompt。 */
(function () {
  'use strict';

  var form = document.getElementById('auth-form');
  var username = document.getElementById('auth-username');
  var password = document.getElementById('auth-password');
  var submit = document.getElementById('auth-submit');
  var error = document.getElementById('auth-error');
  var usersBox = document.getElementById('auth-users');
  var usersList = document.getElementById('auth-user-list');

  function showError(message) {
    if (!error) return;
    error.textContent = message || '';
    error.classList.toggle('show', !!message);
  }

  function renderLoginUsers(rows) {
    if (!usersBox || !usersList) return;
    usersList.innerHTML = '';
    if (!rows || !rows.length) {
      usersBox.hidden = true;
      return;
    }
    rows.forEach(function (row) {
      var item = document.createElement('button');
      item.type = 'button';
      item.className = 'auth-user';
      item.setAttribute('data-username', row.username || '');

      var avatar = document.createElement('img');
      avatar.src = row.avatar_url || 'avatar.php';
      avatar.alt = '';
      avatar.loading = 'lazy';

      var name = document.createElement('span');
      name.textContent = row.username || '';

      item.appendChild(avatar);
      item.appendChild(name);
      item.addEventListener('click', function () {
        if (username) {
          username.value = row.username || '';
          username.focus();
        }
        if (password) password.focus();
        showError('');
      });
      usersList.appendChild(item);
    });
    usersBox.hidden = false;
  }

  if (usersList) {
    fetch('auth.php?action=login-users', { credentials: 'same-origin', cache: 'no-store' })
      .then(function (res) { return res.json(); })
      .then(function (json) {
        if (json && json.ok) renderLoginUsers(json.data || []);
      })
      .catch(function () {});
  }

  function clearAppKeys() {
    try {
      var keys = [];
      for (var i = 0; i < localStorage.length; i++) {
        var key = localStorage.key(i);
        if (key && (key.indexOf('ms_') === 0 || key.indexOf('mc_') === 0)) {
          keys.push(key);
        }
      }
      keys.forEach(function (key) { localStorage.removeItem(key); });
    } catch (e) {}
  }

  if (!form) return;

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    showError('');

    var name = (username && username.value || '').trim();
    var pass = (password && password.value || '');

    if (!name) {
      showError('请输入用户名');
      if (username) username.focus();
      return;
    }
    if (!/^[\u4e00-\u9fa5A-Za-z0-9_.-]{1,32}$/.test(name)) {
      showError('用户名只能包含中文、字母、数字、下划线、点或短横线');
      if (username) username.focus();
      return;
    }
    if (pass.length < 6 || pass.length > 128) {
      showError('密码长度需为 6-128 位');
      if (password) password.focus();
      return;
    }

    submit.disabled = true;
    var original = submit.textContent;
    submit.textContent = '正在验证...';

    fetch('auth.php?action=login', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify({ username: name, password: pass })
    }).then(function (response) {
      return response.json().catch(function () {
        throw new Error('登录接口返回异常');
      }).then(function (json) {
        if (!response.ok || !json.ok) {
          throw new Error(json && json.error ? json.error : '登录失败');
        }
        return json;
      });
    }).then(function () {
      clearAppKeys();
      window.location.replace('./');
    }).catch(function (err) {
      showError(err.message || '登录失败，请稍后重试');
      submit.disabled = false;
      submit.textContent = original;
    });
  });
})();
