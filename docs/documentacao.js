(() => {
  const sidebar = document.querySelector(".sidebar");
  const menuToggle = document.querySelector("[data-menu-toggle]");
  const toc = document.querySelector("[data-toc]");
  const escapeHtml = (value) =>
    value.replace(/[&<>"']/g, (character) => ({
      "&": "&amp;",
      "<": "&lt;",
      ">": "&gt;",
      '"': "&quot;",
      "'": "&#39;",
    })[character]);

  document.querySelectorAll("pre code").forEach((block) => {
    const source = block.textContent;
    const tokens = /("(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|(?:#|\/\/)[^\n]*|\$[\w:.-]+|\b(?:curl\.exe|php|artisan|docker|npm|composer|GET|POST|PUT|PATCH|DELETE|true|false|null)\b|\b\d+(?:\.\d+)?\b)/gi;
    let output = "";
    let offset = 0;

    source.replace(tokens, (token, index) => {
      output += escapeHtml(source.slice(offset, index));
      const escaped = escapeHtml(token);
      let tokenClass = "token-keyword";
      if (/^(["'])/.test(token)) {
        tokenClass = "token-string";
      } else if (/^(#|\/\/)/.test(token)) {
        tokenClass = "token-comment";
      } else if (/^\d/.test(token)) {
        tokenClass = "token-value";
      }
      output += `<span class="${tokenClass}">${escaped}</span>`;
      offset = index + token.length;
      return token;
    });

    output += escapeHtml(source.slice(offset));
    block.innerHTML = output;
  });

  const pageName = window.location.pathname.split("/").pop() || "index.html";
  document.querySelectorAll(".sidebar nav a").forEach((link) => {
    const target = new URL(link.href, window.location.href).pathname.split("/").pop();
    if (target === pageName) {
      link.setAttribute("aria-current", "page");
    }
  });

  if (menuToggle && sidebar) {
    menuToggle.addEventListener("click", () => {
      const isOpen = sidebar.classList.toggle("is-open");
      menuToggle.setAttribute("aria-expanded", String(isOpen));
    });

    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape" && sidebar.classList.contains("is-open")) {
        sidebar.classList.remove("is-open");
        menuToggle.setAttribute("aria-expanded", "false");
        menuToggle.focus();
      }
    });

    document.addEventListener("click", (event) => {
      if (
        sidebar.classList.contains("is-open") &&
        !sidebar.contains(event.target) &&
        !menuToggle.contains(event.target)
      ) {
        sidebar.classList.remove("is-open");
        menuToggle.setAttribute("aria-expanded", "false");
      }
    });
  }

  if (toc) {
    const headings = [...document.querySelectorAll("main h2, main h3")];
    const usedIds = new Set();
    const list = document.createElement("ol");

    headings.forEach((heading) => {
      const slug = heading.textContent
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, "-")
        .replace(/^-|-$/g, "");
      let id = slug || "secao";
      let suffix = 2;
      while (usedIds.has(id) || document.getElementById(id)) {
        id = `${slug || "secao"}-${suffix++}`;
      }
      usedIds.add(id);
      heading.id = id;

      const item = document.createElement("li");
      item.dataset.level = heading.tagName === "H3" ? "3" : "2";
      const link = document.createElement("a");
      link.href = `#${id}`;
      link.textContent = heading.textContent;
      item.append(link);
      list.append(item);
    });

    if (headings.length) {
      toc.append(list);
    } else {
      toc.hidden = true;
    }
  }

  const apiTester = document.querySelector("[data-api-tester]");
  if (apiTester) {
    const baseInput = apiTester.querySelector('[name="base"]');
    const methodInput = apiTester.querySelector('[name="method"]');
    const pathInput = apiTester.querySelector('[name="path"]');
    const tokenInput = apiTester.querySelector('[name="token"]');
    const bodyInput = apiTester.querySelector('[name="body"]');
    const confirmInput = apiTester.querySelector('[name="confirmWrite"]');
    const confirmRow = apiTester.querySelector("[data-api-tester-confirmation]");
    const bodyHint = apiTester.querySelector("[data-api-tester-body-hint]");
    const result = document.querySelector("[data-api-tester-result]");
    const status = document.querySelector("[data-api-tester-status]");
    const output = document.querySelector("[data-api-tester-output]");
    const outputCode = output.querySelector("code");
    const sendButton = apiTester.querySelector('[type="submit"]');
    const clearButton = apiTester.querySelector("[data-api-tester-clear]");
    const writeMethods = new Set(["POST", "PUT", "PATCH", "DELETE"]);

    const setStatus = (message, kind = "") => {
      status.textContent = message;
      status.className = `request-tester-status${kind ? ` is-${kind}` : ""}`;
    };

    const updateMethodFields = () => {
      const method = methodInput.value;
      const isReadOnly = method === "GET";
      bodyInput.disabled = isReadOnly;
      bodyHint.textContent = isReadOnly
        ? "O corpo fica desabilitado para GET."
        : "Quando preenchido, o conteúdo precisa ser JSON válido.";
      confirmRow.hidden = isReadOnly;
      confirmInput.required = !isReadOnly;
      if (isReadOnly) {
        confirmInput.checked = false;
      }
    };

    methodInput.addEventListener("change", updateMethodFields);
    updateMethodFields();

    clearButton.addEventListener("click", () => {
      output.hidden = true;
      outputCode.textContent = "";
      setStatus("Resposta limpa. Os campos da requisição foram mantidos.");
    });

    apiTester.addEventListener("submit", async (event) => {
      event.preventDefault();
      output.hidden = true;
      outputCode.textContent = "";

      const method = methodInput.value;
      if (writeMethods.has(method) && !confirmInput.checked) {
        setStatus("Confirme que a requisição pode alterar dados antes de enviá-la.", "error");
        confirmInput.focus();
        return;
      }

      let base;
      let target;
      let body;
      let headers;

      try {
        base = new URL(baseInput.value.trim());
      } catch {
        setStatus("Informe uma origem válida para a API, como http://localhost:8000.", "error");
        baseInput.focus();
        return;
      }

      if (
        !["http:", "https:"].includes(base.protocol) ||
        base.username ||
        base.password ||
        base.pathname !== "/" ||
        base.search ||
        base.hash
      ) {
        setStatus("A origem deve conter somente http(s)://host[:porta], sem caminho, credenciais ou parâmetros.", "error");
        baseInput.focus();
        return;
      }

      const route = pathInput.value.trim();
      if (
        !route.startsWith("/api/") ||
        route.includes("\\") ||
        route.includes("#") ||
        /[\u0000-\u001f]/.test(route)
      ) {
        setStatus("Informe um caminho interno iniciado por /api/. URLs completas não são aceitas.", "error");
        pathInput.focus();
        return;
      }

      try {
        target = new URL(route, base.origin);
      } catch {
        setStatus("O caminho da API não é válido.", "error");
        pathInput.focus();
        return;
      }

      if (target.origin !== base.origin || !target.pathname.startsWith("/api/")) {
        setStatus("A requisição deve permanecer na origem informada e dentro de /api/.", "error");
        pathInput.focus();
        return;
      }

      headers = new Headers({ Accept: "application/json" });
      const token = tokenInput.value.trim();
      if (/[\r\n]/.test(token)) {
        setStatus("O token não pode conter quebras de linha.", "error");
        tokenInput.focus();
        return;
      }
      if (token) {
        headers.set("Authorization", /^Bearer\s/i.test(token) ? token : `Bearer ${token}`);
      }

      const bodyText = bodyInput.value.trim();
      if (method !== "GET" && bodyText) {
        try {
          body = JSON.stringify(JSON.parse(bodyText));
        } catch {
          setStatus("O corpo informado não é um JSON válido.", "error");
          bodyInput.focus();
          return;
        }
        headers.set("Content-Type", "application/json");
      }

      const controller = new AbortController();
      const timeout = window.setTimeout(() => controller.abort(), 30000);
      const startedAt = performance.now();
      sendButton.disabled = true;
      result.setAttribute("aria-busy", "true");
      setStatus("Enviando requisição...");

      try {
        const response = await fetch(target.href, {
          method,
          headers,
          body,
          credentials: "omit",
          redirect: "error",
          cache: "no-store",
          signal: controller.signal,
        });
        const responseText = await response.text();
        const elapsed = Math.round(performance.now() - startedAt);
        let formatted = responseText || "(resposta sem corpo)";

        try {
          formatted = JSON.stringify(JSON.parse(responseText), null, 2);
        } catch {
          if (!responseText) {
            formatted = "(resposta sem corpo)";
          }
        }

        const truncated = formatted.length > 50000;
        outputCode.textContent = truncated
          ? `${formatted.slice(0, 50000)}\n\n[Resposta truncada para exibição.]`
          : formatted;
        output.hidden = false;
        setStatus(
          `HTTP ${response.status}${response.statusText ? ` ${response.statusText}` : ""} · ${elapsed} ms`,
          response.ok ? "success" : "error",
        );
      } catch (error) {
        const elapsed = Math.round(performance.now() - startedAt);
        const message = error.name === "AbortError"
          ? "Tempo limite excedido (30 s)."
          : `Falha de rede ou CORS após ${elapsed} ms: ${error.message || "não foi possível acessar a API."}`;
        outputCode.textContent = `${message}\nVerifique se o backend está ativo, se a origem está correta e se o CORS permite esta página.`;
        output.hidden = false;
        setStatus("A requisição não recebeu uma resposta acessível.", "error");
      } finally {
        window.clearTimeout(timeout);
        sendButton.disabled = false;
        result.setAttribute("aria-busy", "false");
      }
    });
  }
})();
