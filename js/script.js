document.addEventListener("DOMContentLoaded", () => {
  const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  const typingElement = document.querySelector(".typing-animation");
  if (typingElement) {
    const fullText = typingElement.textContent.trim();
    typingElement.style.visibility = "visible";

    if (reduceMotion) {
      typingElement.textContent = fullText;
    } else {
      typingElement.textContent = "";
      let index = 0;
      const type = () => {
        if (index < fullText.length) {
          typingElement.textContent += fullText.charAt(index);
          index += 1;
          setTimeout(type, 42);
        }
      };
      type();
    }
  }

  const hamburger = document.getElementById("hamburger");
  const navMenu = document.getElementById("navMenu");
  const navLinks = document.querySelectorAll(".nav-link, .nav-cta-mobile");

  const closeMenu = () => {
    navMenu?.classList.remove("active");
    hamburger?.classList.remove("active");
    document.body.classList.remove("menu-open");
    if (hamburger) hamburger.setAttribute("aria-expanded", "false");
    if (hamburger) hamburger.setAttribute("aria-label", "Open menu");
  };

  if (hamburger && navMenu) {
    hamburger.addEventListener("click", () => {
      const isOpen = navMenu.classList.toggle("active");
      hamburger.classList.toggle("active", isOpen);
      document.body.classList.toggle("menu-open", isOpen);
      hamburger.setAttribute("aria-expanded", String(isOpen));
      hamburger.setAttribute("aria-label", isOpen ? "Close menu" : "Open menu");
    });
  }

  navLinks.forEach((link) => {
    link.addEventListener("click", closeMenu);
  });

  document.addEventListener("click", (event) => {
    if (!navMenu?.classList.contains("active")) return;
    const target = event.target;
    if (!(target instanceof Node)) return;
    if (navMenu.contains(target) || hamburger?.contains(target)) return;
    closeMenu();
  });

  const sections = document.querySelectorAll("section[id]");
  const highlightNav = () => {
    let current = "home";
    sections.forEach((section) => {
      if (window.scrollY >= section.offsetTop - 140) {
        current = section.id;
      }
    });
    document.querySelectorAll(".nav-link").forEach((link) => {
      link.classList.toggle("active", link.getAttribute("href") === `#${current}`);
    });
  };
  window.addEventListener("scroll", highlightNav, { passive: true });

  document.querySelectorAll('a[href^="#"]').forEach((anchor) => {
    anchor.addEventListener("click", (event) => {
      const href = anchor.getAttribute("href");
      if (!href || href === "#") return;
      const target = document.querySelector(href);
      if (!target) return;
      event.preventDefault();
      window.scrollTo({
        top: target.offsetTop - 72,
        behavior: reduceMotion ? "auto" : "smooth",
      });
    });
  });

  const toast = document.getElementById("toast");
  const showToast = (message) => {
    if (!toast) return;
    toast.textContent = message;
    toast.classList.add("show");
    setTimeout(() => toast.classList.remove("show"), 3200);
  };

  const contactForm = document.getElementById("contactForm");
  const contactStatus = document.getElementById("contactStatus");
  if (contactForm) {
    const setFormStatus = (state, text, mailtoHref = "") => {
      if (!contactStatus) return;
      contactStatus.hidden = false;
      contactStatus.dataset.state = state;
      contactStatus.textContent = text;
      if (mailtoHref) {
        contactStatus.append(" ");
        const link = document.createElement("a");
        link.href = mailtoHref;
        link.textContent = "Open Email App";
        contactStatus.appendChild(link);
      }
    };

    const clearFormStatus = () => {
      if (!contactStatus) return;
      contactStatus.hidden = true;
      contactStatus.textContent = "";
      delete contactStatus.dataset.state;
    };

    contactForm.addEventListener("submit", async (event) => {
      event.preventDefault();
      clearFormStatus();

      const nameInput = contactForm.querySelector("#name");
      const emailInput = contactForm.querySelector("#email");
      const messageInput = contactForm.querySelector("#message");
      const honeyInput = contactForm.querySelector('input[name="_honey"]');
      const submitButton = contactForm.querySelector('button[type="submit"]');
      const buttonLabel = submitButton?.querySelector(".button-label");
      const defaultButtonText = buttonLabel?.textContent || "Send Requirement";

      const name = nameInput?.value.trim() || "";
      const email = emailInput?.value.trim() || "";
      const message = messageInput?.value.trim() || "";
      const honey = honeyInput?.value.trim() || "";
      const recipient = contactForm.dataset.recipient || "sadanandanmandal6207@gmail.com";
      const web3formsKey = (contactForm.dataset.web3formsKey || "").trim();

      if (honey) {
        contactForm.reset();
        setFormStatus("success", "Thanks — your requirement has been received.");
        return;
      }

      if (name.length < 2) {
        showToast("Please enter your name (at least 2 characters).");
        setFormStatus("error", "Please enter your name (at least 2 characters).");
        nameInput?.focus();
        return;
      }

      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        showToast("Please enter a valid email address.");
        setFormStatus("error", "Please enter a valid email address.");
        emailInput?.focus();
        return;
      }

      if (message.length < 5) {
        showToast("Please enter your requirement or message.");
        setFormStatus("error", "Please share a few details about your requirement (at least 5 characters).");
        messageInput?.focus();
        return;
      }

      if (window.location.protocol === "file:") {
        const subject = encodeURIComponent(`Portfolio requirement from ${name}`);
        const body = encodeURIComponent(`Name: ${name}\nEmail: ${email}\n\nRequirement:\n${message}`);
        const mailtoUrl = `mailto:${recipient}?subject=${subject}&body=${body}`;
        setFormStatus(
          "warning",
          "Browser security blocks email APIs on file:// URLs. Open this site via http://localhost or Live Server, or",
          mailtoUrl
        );
        showToast("Open via localhost or Live Server to send automatically.");
        return;
      }

      if (submitButton) submitButton.disabled = true;
      if (buttonLabel) buttonLabel.textContent = "Sending...";

      const tryPhpBackend = async () => {
        if ((window.location.hostname || "").endsWith("github.io")) {
          return { available: false };
        }
        const formData = new FormData(contactForm);
        const response = await fetch(contactForm.action, {
          method: "POST",
          headers: { Accept: "application/json" },
          body: formData,
        });
        const rawText = await response.text();
        let data = null;
        try {
          data = JSON.parse(rawText);
        } catch {
          return { available: false };
        }
        return { available: true, ok: response.ok, status: response.status, data };
      };

      const tryWeb3Forms = async () => {
        if (!web3formsKey) {
          const err = new Error("Web3Forms access key is not configured yet.");
          err.needsSetup = true;
          throw err;
        }
        const response = await fetch("https://api.web3forms.com/submit", {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
          },
          body: JSON.stringify({
            access_key: web3formsKey,
            subject: `New portfolio requirement from ${name}`,
            from_name: "Sadanandan Kumar Portfolio",
            replyto: email,
            botcheck: "",
            name,
            email,
            message,
          }),
        });
        const rawText = await response.text();
        let data = null;
        try {
          data = JSON.parse(rawText);
        } catch {
          throw new Error("Unexpected response from email service.");
        }
        if (!response.ok || data?.success !== true) {
          throw new Error(String(data?.message || "Email relay could not deliver the message."));
        }
        return data;
      };

      try {
        let delivered = false;
        let phpResult = null;

        try {
          phpResult = await tryPhpBackend();
        } catch {
          phpResult = { available: false };
        }

        if (phpResult.available && phpResult.ok && phpResult.data?.success) {
          delivered = true;
        } else if (
          phpResult.available &&
          phpResult.status >= 400 &&
          phpResult.status < 500 &&
          !phpResult.data?.fallback
        ) {
          throw new Error(phpResult.data?.message || "Please check your form entries.");
        } else {
          await tryWeb3Forms();
          delivered = true;
        }

        if (delivered) {
          const firstName = name.split(" ")[0];
          const okMsg = `Thanks ${firstName} — your requirement has been sent!`;
          showToast(okMsg);
          setFormStatus("success", okMsg);
          contactForm.reset();
        }
      } catch (error) {
        const errMsg = error instanceof Error ? error.message : "Could not send message.";
        const subject = encodeURIComponent(`Portfolio requirement from ${name}`);
        const body = encodeURIComponent(`Name: ${name}\nEmail: ${email}\n\nRequirement:\n${message}`);
        const mailtoUrl = `mailto:${recipient}?subject=${subject}&body=${body}`;
        if (error && error.needsSetup) {
          const setupMsg = "Contact form needs a free Web3Forms key in index.html (data-web3forms-key) to send on GitHub Pages, or";
          showToast("Add your free Web3Forms key to activate live email.");
          setFormStatus("warning", setupMsg, mailtoUrl);
        } else {
          showToast("Could not reach the email service right now.");
          setFormStatus("error", `${errMsg} You can retry or`, mailtoUrl);
        }
        console.error("Contact form delivery failed:", error);
      } finally {
        if (submitButton) submitButton.disabled = false;
        if (buttonLabel) buttonLabel.textContent = defaultButtonText;
      }
    });
  }

  if (!reduceMotion) {
    const observer = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            entry.target.style.opacity = "1";
            entry.target.style.transform = "translateY(0)";
          }
        });
      },
      { threshold: 0.12, rootMargin: "0px 0px -60px 0px" }
    );

    document.querySelectorAll(".project-card, .skill-category, .timeline-item, .stat").forEach((el) => {
      el.style.opacity = "0";
      el.style.transform = "translateY(18px)";
      el.style.transition = "opacity 0.55s ease, transform 0.55s ease";
      observer.observe(el);
    });
  }

  const portraitStage = document.getElementById("portraitStage");
  const portraitCard = document.getElementById("portraitCard");
  if (portraitStage && portraitCard && !reduceMotion) {
    let rotationX = 0;
    let rotationY = 0;
    let targetX = 0;
    let targetY = 0;

    portraitStage.addEventListener("mousemove", (event) => {
      const rect = portraitStage.getBoundingClientRect();
      const x = event.clientX - rect.left - rect.width / 2;
      const y = event.clientY - rect.top - rect.height / 2;
      targetY = (x / (rect.width / 2)) * 10;
      targetX = (y / (rect.height / 2)) * -10;
    });

    portraitStage.addEventListener("mouseleave", () => {
      targetX = 0;
      targetY = 0;
    });

    const animate = () => {
      rotationX += (targetX - rotationX) * 0.08;
      rotationY += (targetY - rotationY) * 0.08;
      portraitCard.style.transform = `rotateX(${rotationX}deg) rotateY(${rotationY}deg)`;
      requestAnimationFrame(animate);
    };
    animate();
  }

  document.querySelectorAll(".filter-btn").forEach((button) => {
    button.addEventListener("click", () => {
      const filter = button.dataset.filter;
      document.querySelectorAll(".filter-btn").forEach((btn) => btn.classList.toggle("active", btn === button));
      document.querySelectorAll(".project-card").forEach((card) => {
        const show = filter === "all" || card.dataset.category === filter;
        card.classList.toggle("is-hidden", !show);
      });
    });
  });
});
