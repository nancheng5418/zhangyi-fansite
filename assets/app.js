/* ===========================================================
   张译 · 译家人 — 前端交互
   依赖 window.APP（用户、csrf、page）
   =========================================================== */
(function () {
  'use strict';

  var APP = window.APP || { user: null, csrf: '', page: '' };
  var $ = function (s, root) { return (root || document).querySelector(s); };
  var $$ = function (s, root) { return Array.prototype.slice.call((root || document).querySelectorAll(s)); };

  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function api(action, opts) {
    opts = opts || {};
    var method = opts.method || 'GET';
    var url = 'api.php?action=' + encodeURIComponent(action);
    if (opts.params) {
      Object.keys(opts.params).forEach(function (k) {
        if (opts.params[k] !== undefined && opts.params[k] !== '') {
          url += '&' + encodeURIComponent(k) + '=' + encodeURIComponent(opts.params[k]);
        }
      });
    }
    var init = { method: method, headers: { Accept: 'application/json' }, credentials: 'same-origin' };
    if (method === 'POST') {
      init.headers['Content-Type'] = 'application/json';
      init.headers['X-CSRF-Token'] = APP.csrf;
      init.body = JSON.stringify(Object.assign({}, opts.data || {}, { action: action }));
    }
    return fetch(url, init).then(function (res) {
      return res.json().catch(function () {
        return { ok: false, error: '服务器返回格式异常，请刷新重试' };
      }).then(function (json) {
        if (!json.ok) throw new Error(json.error || '操作失败');
        return json;
      });
    });
  }

  /* ---------- 作品筛选 ---------- */
  var filterBox = $('#workFilters');
  if (filterBox) {
    filterBox.addEventListener('click', function (e) {
      var btn = e.target.closest('.filter');
      if (!btn) return;
      $$('.filter', filterBox).forEach(function (b) { b.classList.remove('on'); });
      btn.classList.add('on');
      var type = btn.getAttribute('data-type');
      $$('#workGrid .work-card').forEach(function (card) {
        var hit = type === 'all' || card.getAttribute('data-type') === type;
        if (hit) card.removeAttribute('hidden');
        else card.setAttribute('hidden', 'hidden');
      });
    });
  }

  /* ---------- 社区 ---------- */
  var feed = $('#feed');
  if (feed) {
    var state = { filter: 'all', sort: 'new', posts: [] };
    var feedStat = $('#feedStat');
    var sortBtn = $('#sortBtn');

    function skeleton(text) {
      feed.innerHTML = '<div class="empty"><span>' + esc(text) + '</span></div>';
    }

    function renderFeed(data) {
      state.posts = data.posts || [];
      if (feedStat) feedStat.textContent = '共 ' + (data.total || 0) + ' 条 · 显示 ' + state.posts.length + ' 条';
      if (!state.posts.length) {
        skeleton(state.filter === 'mine' ? '你还没有发过帖子，写下第一条吧。' : '这个话题还没有帖子，来写下第一条。');
        return;
      }
      feed.innerHTML = state.posts.map(function (p) {
        var comments = (p.comments || []).map(function (c) {
          return '<div class="reply' + (c.is_ai ? ' is-ai' : '') + '">' +
            (c.avatar ? '<img class="reply-avatar" src="' + esc(c.avatar) + '" alt="">' : '') +
            '<b>' + esc(c.name) + '</b>' +
            (c.is_ai ? '<em class="ai-tag">AI</em>' : '') +
            (c.reply_to_name ? '<i class="reply-at">回 @' + esc(c.reply_to_name) + '</i>' : '') +
            '<span class="reply-text">' + esc(c.text) + '</span>' +
            (c.likes > 0 ? '<span class="reply-like">♥ ' + c.likes + '</span>' : '') +
            '<span class="reply-time">' + esc(c.ago) + '</span></div>';
        }).join('');
        var avatar = p.avatar
          ? '<div class="avatar has-img"><img src="' + esc(p.avatar) + '" alt="' + esc(p.name) + '"></div>'
          : '<div class="avatar"><span>' + esc((p.name || '译').slice(0, 1)) + '</span></div>';
        return '' +
          '<article class="post" data-id="' + p.id + '">' +
            avatar +
            '<div class="post-body">' +
              '<div class="post-head">' +
                '<span class="p-name">' + esc(p.name) + '</span>' +
                '<span class="p-topic">' + esc(p.topic) + '</span>' +
                '<span class="p-time">' + esc(p.ago) + '</span>' +
              '</div>' +
              '<p class="p-text">' + esc(p.text) + '</p>' +
              '<div class="p-actions">' +
                '<button type="button" class="p-act like' + (p.liked ? ' liked' : '') + '" data-act="like">' +
                  '<span>' + (p.liked ? '♥' : '♡') + '</span><span>' + p.likes + '</span>' +
                '</button>' +
                '<button type="button" class="p-act" data-act="reply"><span>回应</span><span>' + (p.comments || []).length + '</span></button>' +
                (p.can_delete ? '<button type="button" class="p-act del" data-act="del">删除</button>' : '') +
              '</div>' +
              '<div class="reply-box">' +
                '<textarea class="reply-input" maxlength="200" placeholder="回应这条帖子（以当前账号发布）"></textarea>' +
                '<button type="button" class="reply-send" data-act="send">发送回应</button>' +
              '</div>' +
              (comments ? '<div class="replies">' + comments + '</div>' : '') +
            '</div>' +
          '</article>';
      }).join('');
    }

    function loadFeed() {
      skeleton('正在载入社区内容…');
      var params = { sort: state.sort };
      if (state.filter === 'mine') params.mine = '1';
      else if (state.filter !== 'all') params.topic = state.filter;

      api('posts', { params: params }).then(function (data) {
        renderFeed(data);
      }).catch(function (err) {
        skeleton(err.message || '载入失败，请刷新重试。');
      });
    }

    feed.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-act]');
      if (!btn) return;
      var post = btn.closest('.post');
      var id = Number(post.getAttribute('data-id'));
      var act = btn.getAttribute('data-act');

      if (act === 'like') {
        api('like', { method: 'POST', data: { post_id: id } }).then(function (r) {
          var item = state.posts.filter(function (p) { return p.id === id; })[0];
          if (item) { item.liked = r.liked; item.likes = r.likes; }
          var likeBtn = $('.like', post);
          likeBtn.classList.toggle('liked', r.liked);
          $('span', likeBtn).textContent = r.liked ? '♥' : '♡';
          $$('span', likeBtn)[1].textContent = r.likes;
        }).catch(function (err) {
          if (!APP.user) { window.location.href = 'login.php'; return; }
          alert(err.message);
        });
        return;
      }

      if (act === 'reply') {
        var box = $('.reply-box', post);
        box.classList.toggle('open');
        if (box.classList.contains('open')) $('.reply-input', box).focus();
        return;
      }

      if (act === 'send') {
        var ta = $('.reply-input', post);
        var text = ta.value.trim();
        if (!text) { ta.focus(); return; }
        btn.disabled = true;
        api('comment', { method: 'POST', data: { post_id: id, content: text } }).then(function () {
          ta.value = '';
          btn.disabled = false;
          loadFeed();
        }).catch(function (err) {
          btn.disabled = false;
          if (!APP.user) { window.location.href = 'login.php'; return; }
          alert(err.message);
        });
        return;
      }

      if (act === 'del') {
        if (!window.confirm('删除这条帖子？删除后无法恢复。')) return;
        api('delete_post', { method: 'POST', data: { post_id: id } }).then(loadFeed).catch(function (err) {
          alert(err.message);
        });
      }
    });

    $('#feedFilters').addEventListener('click', function (e) {
      var btn = e.target.closest('.f-filt');
      if (!btn) return;
      $$('.f-filt', $('#feedFilters')).forEach(function (b) { b.classList.remove('on'); });
      btn.classList.add('on');
      state.filter = btn.getAttribute('data-f');
      loadFeed();
    });

    if (sortBtn) {
      sortBtn.addEventListener('click', function () {
        state.sort = state.sort === 'new' ? 'hot' : 'new';
        sortBtn.setAttribute('data-sort', state.sort);
        sortBtn.textContent = state.sort === 'new' ? '最新优先' : '最热优先';
        loadFeed();
      });
    }

    /* 发帖 */
    var publishBtn = $('#publishBtn');
    if (publishBtn) {
      var postInput = $('#postInput');
      var charCount = $('#charCount');
      var topicEl = document.querySelector('.topic-btn.on');
      var topic = topicEl ? topicEl.getAttribute('data-topic') : '#观后感';
      var tip = $('#composerTip');

      postInput.addEventListener('input', function () {
        charCount.textContent = postInput.value.length + ' / 400';
        charCount.classList.toggle('over', postInput.value.length >= 400);
      });

      $('#topicPicker').addEventListener('click', function (e) {
        var b = e.target.closest('.topic-btn');
        if (!b) return;
        $$('.topic-btn').forEach(function (x) { x.classList.remove('on'); });
        b.classList.add('on');
        topic = b.getAttribute('data-topic');
      });

      publishBtn.addEventListener('click', function () {
        var text = postInput.value.trim();
        if (!text) { postInput.focus(); return; }
        publishBtn.disabled = true;
        tip.textContent = '发布中…';
        api('create_post', { method: 'POST', data: { topic: topic, content: text } }).then(function (r) {
          publishBtn.disabled = false;
          tip.textContent = '已发布，感谢你的分享。';
          postInput.value = '';
          charCount.textContent = '0 / 400';
          state.filter = 'all';
          $$('.f-filt').forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-f') === 'all'); });
          loadFeed();
          if (feed && feed.scrollIntoView) feed.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }).catch(function (err) {
          publishBtn.disabled = false;
          tip.textContent = err.message;
        });
      });
    }

    /* 投票 */
    var pollBox = $('#pollBox');
    var pollTotal = $('#pollTotal');
    var pollTip = $('#pollTip');

    function renderPoll(data) {
      var total = data.total || 0;
      pollTotal.textContent = total + ' 票';
      var mine = data.mine || [];
      pollBox.innerHTML = (data.items || []).map(function (it) {
        var pct = total ? Math.round((it.votes / total) * 100) : 0;
        var isMine = mine.indexOf(it.item) !== -1;
        return '<button type="button" class="poll-opt' + (isMine ? ' mine' : '') + '" data-item="' + esc(it.item) + '">' +
          '<span class="poll-row"><span class="poll-name">' + esc(it.item) + (isMine ? ' ✓' : '') + '</span><span class="poll-pct">' + pct + '%</span></span>' +
          '<span class="poll-bar"><i style="width:' + pct + '%"></i></span>' +
        '</button>';
      }).join('');
      if (!data.can_vote) {
        pollTip.textContent = '登录后每个账号每部作品可投一票（再点一次可取消）。';
      } else {
        pollTip.textContent = '每部作品限投一票，再点一次取消。';
      }
    }

    function loadPoll() {
      api('poll').then(renderPoll).catch(function (err) {
        pollBox.innerHTML = '<p class="loading-line">' + esc(err.message) + '</p>';
      });
    }

    pollBox.addEventListener('click', function (e) {
      var btn = e.target.closest('.poll-opt');
      if (!btn) return;
      if (!APP.user) { pollTip.textContent = '请先登录再投票。'; return; }
      api('vote', { method: 'POST', data: { item: btn.getAttribute('data-item') } }).then(function () {
        loadPoll();
      }).catch(function (err) { pollTip.textContent = err.message; });
    });

    loadFeed();
    loadPoll();
  }

  /* ---------- 登录 / 注册（邮箱验证码合并入口） ---------- */
  var emailStep = $('#emailStep');
  if (emailStep) {
    var authMsg = $('#authMsg');
    var codeBox = $('#codeBox');
    var sendBtn = $('#sendCodeBtn');
    var resendBtn = $('#resendBtn');
    var resendHint = $('#resendHint');
    var cooldownTimer = null;
    var cooldown = 0;

    function authMsgShow(el, text, good) {
      if (!el) return;
      el.textContent = text;
      el.className = 'form-msg ' + (good ? 'good' : 'bad');
    }

    function refreshCaptcha(scope) {
      var img = scope === 'pwd' ? $('#captchaPwd') : $('#captchaEmail');
      if (img) img.src = 'captcha.php?scope=' + scope + '&t=' + Date.now();
    }

    function startCooldown(sec) {
      cooldown = sec;
      if (cooldownTimer) clearInterval(cooldownTimer);
      var tick = function () {
        if (cooldown <= 0) {
          clearInterval(cooldownTimer);
          cooldownTimer = null;
          sendBtn.disabled = false;
          sendBtn.textContent = '重新发送验证码';
          if (resendBtn) { resendBtn.disabled = false; resendBtn.textContent = '重新发送'; }
          if (resendHint) resendHint.textContent = '重新发送需再填一次人机验证';
          return;
        }
        sendBtn.disabled = true;
        sendBtn.textContent = '已发送（' + cooldown + 's）';
        if (resendBtn) { resendBtn.disabled = true; resendBtn.textContent = '重发（' + cooldown + 's）'; }
        if (resendHint) resendHint.textContent = cooldown + ' 秒后可重新发送（需再填人机验证）';
        cooldown--;
      };
      tick();
      cooldownTimer = setInterval(tick, 1000);
    }

    function sendCode() {
      var email = $('#authEmail').value.trim();
      var captcha = $('#authCaptcha').value.trim();
      if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        authMsgShow(authMsg, '请输入正确的邮箱地址', false);
        $('#authEmail').focus();
        return;
      }
      if (captcha.length < 4) {
        authMsgShow(authMsg, '请输入图中 4 位人机验证字符', false);
        $('#authCaptcha').focus();
        return;
      }
      sendBtn.disabled = true;
      if (resendBtn) resendBtn.disabled = true;
      authMsgShow(authMsg, '正在发送验证码…', true);
      api('send_code', { method: 'POST', data: { email: email, captcha: captcha } }).then(function (r) {
        codeBox.hidden = false;
        $('#authCaptcha').value = '';
        refreshCaptcha('email');
        startCooldown(Number(r.resend_after) || 60);
        if (r.dev_code) {
          $('#authCode').value = r.dev_code;
          authMsgShow(authMsg, '测试模式验证码：' + r.dev_code + '（已自动填入，可直接点验证）', true);
        } else {
          authMsgShow(authMsg, r.message || '验证码已发送，请查收邮箱（含垃圾邮件箱）', true);
        }
        $('#authCode').focus();
      }).catch(function (err) {
        sendBtn.disabled = false;
        sendBtn.textContent = '发送 6 位验证码';
        if (resendBtn) resendBtn.disabled = false;
        authMsgShow(authMsg, err.message, false);
        $('#authCaptcha').value = '';
        refreshCaptcha('email');
      });
    }

    sendBtn.addEventListener('click', sendCode);
    if (resendBtn) resendBtn.addEventListener('click', sendCode);
    $('#refreshEmail').addEventListener('click', function () { refreshCaptcha('email'); });
    $('#captchaEmail').addEventListener('click', function () { refreshCaptcha('email'); });

    $('#verifyBtn').addEventListener('click', function () {
      var email = $('#authEmail').value.trim();
      var code = $('#authCode').value.trim();
      if (!/^\d{6}$/.test(code)) {
        authMsgShow(authMsg, '请输入 6 位数字验证码', false);
        $('#authCode').focus();
        return;
      }
      var btn = this;
      btn.disabled = true;
      authMsgShow(authMsg, '正在验证…', true);
      api('verify_code', { method: 'POST', data: { email: email, code: code } }).then(function (r) {
        if (r.registered) {
          window.location.href = 'community.php';
          return;
        }
        emailStep.hidden = true;
        $('#completeStep').hidden = false;
        $('#verifiedEmail').textContent = r.email || email;
        authMsgShow($('#registerMsg'), '邮箱验证通过，设置昵称和密码即可完成注册。', true);
        $('#regUser').focus();
      }).catch(function (err) {
        btn.disabled = false;
        authMsgShow(authMsg, err.message, false);
      });
    });

    $('#registerBtn').addEventListener('click', function () {
      var msg = $('#registerMsg');
      var btn = this;
      var username = $('#regUser').value.trim();
      var p1 = $('#regPass').value;
      var p2 = $('#regPass2').value;
      if (!username) { $('#regUser').focus(); authMsgShow(msg, '请填写昵称', false); return; }
      if (p1.length < 6) { authMsgShow(msg, '密码至少 6 位', false); return; }
      if (p1 !== p2) { authMsgShow(msg, '两次输入的密码不一致', false); return; }
      btn.disabled = true;
      authMsgShow(msg, '正在创建账号…', true);
      api('register', { method: 'POST', data: { username: username, password: p1, password2: p2 } }).then(function () {
        window.location.href = 'community.php';
      }).catch(function (err) {
        btn.disabled = false;
        authMsgShow(msg, err.message, false);
      });
    });

    /* 昵称 + 密码登录备用入口 */
    var pwdForm = $('#passwordForm');
    var pwdToggle = $('#pwdToggle');
    var completeStep = $('#completeStep');
    var completeWasVisible = false;
    pwdToggle.addEventListener('click', function () {
      var closing = !pwdForm.hidden;
      if (!closing) {
        completeWasVisible = !completeStep.hidden;
        pwdForm.hidden = false;
        emailStep.hidden = true;
        completeStep.hidden = true;
        pwdToggle.textContent = '收起来，改用邮箱验证码';
        refreshCaptcha('pwd');
        $('#loginUser').focus();
      } else {
        pwdForm.hidden = true;
        emailStep.hidden = completeWasVisible;
        completeStep.hidden = !completeWasVisible;
        pwdToggle.textContent = '改用昵称 + 密码登录';
      }
    });
    $('#refreshPwd').addEventListener('click', function () { refreshCaptcha('pwd'); });
    $('#captchaPwd').addEventListener('click', function () { refreshCaptcha('pwd'); });

    pwdForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var msg = $('#loginMsg');
      var btn = $('button[type=submit]', pwdForm);
      var captcha = $('#loginCaptcha').value.trim();
      if (captcha.length < 4) {
        authMsgShow(msg, '请输入图中 4 位人机验证字符', false);
        return;
      }
      btn.disabled = true;
      authMsgShow(msg, '登录中…', true);
      api('login', {
        method: 'POST',
        data: {
          username: $('#loginUser').value.trim(),
          password: $('#loginPass').value,
          captcha: captcha
        }
      }).then(function () {
        window.location.href = 'community.php';
      }).catch(function (err) {
        btn.disabled = false;
        authMsgShow(msg, err.message, false);
        $('#loginCaptcha').value = '';
        refreshCaptcha('pwd');
      });
    });

    if (window.location.hash === '#register') {
      authMsgShow(authMsg, '输入邮箱并完成人机验证，就能直接注册或登录。', true);
    }
  }
})();
