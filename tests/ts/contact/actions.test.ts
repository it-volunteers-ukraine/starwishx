/**
 * The contact form: fields kept by name, validation before anything is
 * sent (first invalid field focused), the native submit cancelled, the
 * server's own message on failure, and messages that hide after their time
 * without an older timer cutting a newer one short.
 *
 * File: tests/ts/contact/actions.test.ts
 */
import {
  afterEach,
  beforeEach,
  describe,
  expect,
  it,
  vi,
} from "vite-plus/test";
import {
  cancelPendingHides,
  contactActions,
} from "../../../inc/contact/Assets/contact/actions.ts";
import { contactCallbacks } from "../../../inc/contact/Assets/contact/callbacks.ts";
import { contactGetters } from "../../../inc/contact/Assets/contact/getters.ts";
import { setPhoneWidget } from "../../../inc/contact/Assets/contact/phone.ts";
import type {
  ContactField,
  ContactServerState,
  ContactState,
} from "../../../inc/contact/Assets/types.ts";
import type { PhoneWidget } from "../../../inc/shared/Assets/phone-widget.ts";
import {
  extendState,
  type SyncAwareAction,
} from "../../../inc/shared/Assets/store-utils.ts";
import { fake } from "../support/interactivity.ts";

const REST_URL = "https://site.test/wp-json/contact/v1/";
const MESSAGES = {
  required: "Please fill in this field",
  invalidEmail: "Invalid email address",
  invalidPhone: "Invalid phone number",
  successTitle: "Thank you!",
  successText: "Sent.",
  errorText: "Something went wrong.",
};

const fetchMock = vi.fn<typeof fetch>();
let state: ContactState;
let form: HTMLFormElement;
let inputs: Record<ContactField | "honeypot", HTMLInputElement>;

const json = (body: unknown, status = 200) =>
  new Response(JSON.stringify(body), {
    status,
    headers: { "Content-Type": "application/json" },
  });

const sent = () => json({ message: "Message sent successfully!" });

function input(name: string, required = false): HTMLInputElement {
  const element = new HTMLInputElement();
  element.name = name;
  element.required = required;
  return element;
}

/** Type `value` into the field, as its input event does. */
function type(field: ContactField, value: string): void {
  inputs[field].value = value;
  fake.ref = inputs[field];
  contactActions.updateField();
}

/** Fill every field validly. */
function fillIn(): void {
  type("name", "Olena");
  type("email", "olena@example.com");
  type("message", "Hello");
}

/** Submit through the action, as data-wp-on--submit does. */
async function submit(): Promise<Event> {
  fake.ref = form;
  const event = new Event("submit", { cancelable: true });
  const action: SyncAwareAction = contactActions.submit;
  const done: unknown = action(event);
  await done;
  return event;
}

/** The JSON body of the one request sent. */
function sentBody(): unknown {
  const body = fetchMock.mock.calls[0]?.[1]?.body;
  return typeof body === "string" ? JSON.parse(body) : undefined;
}

/** The widget's setNumber, for the reset check. */
const setNumber = vi.fn<(number: string) => void>();

function phoneWidget(valid: boolean): PhoneWidget {
  return {
    setNumber,
    getNumber: () => "+380501234567",
    isValidNumber: () => valid,
    getSelectedCountryData: () => ({ iso2: "ua" }),
  };
}

beforeEach(() => {
  const server: ContactServerState = {
    config: {
      nonce: "nonce-1",
      restUrl: REST_URL,
      charLimit: 500,
      excludedPhoneCountries: ["ru", "kz"],
      messages: MESSAGES,
    },
    fields: { name: "", phone: "", email: "", message: "" },
    errors: { name: null, phone: null, email: null, message: null },
    isSubmitting: false,
    showSuccess: false,
    serverError: null,
  };
  state = extendState(server, contactGetters);
  fake.stores.set("contact", state);

  inputs = {
    name: input("name", true),
    phone: input("phone"),
    email: input("email", true),
    message: input("message", true),
    honeypot: input("honeypot"),
  };
  form = new HTMLFormElement();
  form.append(...Object.values(inputs));

  setPhoneWidget(null);
  cancelPendingHides();
  fetchMock.mockReset();
  vi.stubGlobal("fetch", fetchMock);
});

afterEach(() => {
  vi.useRealTimers();
});

describe("updateField", () => {
  it("keeps the value and clears the field's error once filled", () => {
    state.errors.name = MESSAGES.required;
    type("name", "Olena");
    expect(state.fields.name).toBe("Olena");
    expect(state.errors.name).toBeNull();
  });

  it("keeps the error while the field is blank", () => {
    state.errors.name = MESSAGES.required;
    type("name", "   ");
    expect(state.errors.name).toBe(MESSAGES.required);
  });

  it("ignores a control that isn't one of the fields", () => {
    fake.ref = inputs.honeypot;
    inputs.honeypot.value = "bot";
    contactActions.updateField();
    expect(state.fields).toEqual({
      name: "",
      phone: "",
      email: "",
      message: "",
    });
  });
});

describe("counterText", () => {
  it("counts the message against the limit", () => {
    type("message", "Hello");
    expect(state.counterText).toBe("5/500");
  });
});

describe("invalid", () => {
  it("follows each field's error, for aria-invalid", async () => {
    type("message", "Hello");
    await submit();
    expect(state.invalid).toEqual({
      name: true,
      phone: false,
      email: true,
      message: false,
    });

    type("name", "Olena");
    expect(state.invalid.name).toBe(false);
  });
});

describe("statusText", () => {
  it("announces the success only while it shows", () => {
    expect(state.statusText).toBe("");
    state.showSuccess = true;
    expect(state.statusText).toBe(
      `${MESSAGES.successTitle} ${MESSAGES.successText}`,
    );
  });
});

describe("submit", () => {
  it("ignores a second submit while one is on its way", async () => {
    fillIn();
    const { promise, resolve } = Promise.withResolvers<Response>();
    fetchMock.mockReturnValueOnce(promise);

    fake.ref = form;
    const action: SyncAwareAction = contactActions.submit;
    const first: unknown = action(new Event("submit", { cancelable: true }));
    expect(state.isSubmitting).toBe(true);

    const second = await submit();
    expect(second.defaultPrevented).toBe(true);
    expect(fetchMock).toHaveBeenCalledOnce();

    resolve(sent());
    await first;
    expect(state.showSuccess).toBe(true);
  });

  it("cancels the native submit", async () => {
    fillIn();
    fetchMock.mockResolvedValueOnce(sent());
    const event = await submit();
    expect(event.defaultPrevented).toBe(true);
  });

  it("marks empty required fields, focuses the first, sends nothing", async () => {
    const focus = vi.spyOn(inputs.name, "focus");
    type("message", "Hello");
    await submit();
    expect(state.errors).toEqual({
      name: MESSAGES.required,
      phone: null,
      email: MESSAGES.required,
      message: null,
    });
    expect(focus).toHaveBeenCalledOnce();
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it("refuses a malformed email", async () => {
    const focus = vi.spyOn(inputs.email, "focus");
    fillIn();
    type("email", "olena@example");
    await submit();
    expect(state.errors.email).toBe(MESSAGES.invalidEmail);
    expect(focus).toHaveBeenCalledOnce();
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it("refuses a phone number the widget rejects", async () => {
    setPhoneWidget(phoneWidget(false));
    fillIn();
    type("phone", "123");
    await submit();
    expect(state.errors.phone).toBe(MESSAGES.invalidPhone);
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it("sends the fields with the international number, then resets the form", async () => {
    vi.useFakeTimers();
    setNumber.mockClear();
    setPhoneWidget(phoneWidget(true));
    fillIn();
    type("phone", "050 123 45 67");
    fetchMock.mockResolvedValueOnce(sent());

    await submit();

    expect(fetchMock).toHaveBeenCalledExactlyOnceWith(
      `${REST_URL}send`,
      expect.objectContaining({ method: "POST" }),
    );
    expect(sentBody()).toEqual({
      name: "Olena",
      phone: "+380501234567",
      email: "olena@example.com",
      message: "Hello",
      honeypot: "",
    });
    expect(state.showSuccess).toBe(true);
    expect(state.isSubmitting).toBe(false);
    expect(state.fields.name).toBe("");
    expect(inputs.name.value).toBe("");
    expect(setNumber).toHaveBeenCalledWith("");

    vi.advanceTimersByTime(3000);
    expect(state.showSuccess).toBe(false);
  });

  it("sends the honeypot as filled in", async () => {
    fillIn();
    inputs.honeypot.value = "bot";
    fetchMock.mockResolvedValueOnce(sent());
    await submit();
    expect(sentBody()).toMatchObject({ honeypot: "bot" });
  });

  it("shows the server's message, then hides it", async () => {
    vi.useFakeTimers();
    fillIn();
    fetchMock.mockResolvedValueOnce(
      json({ code: "rest_rate_limited", message: "Limit reached." }, 429),
    );
    await submit();
    expect(state.serverError).toBe("Limit reached.");
    expect(state.isSubmitting).toBe(false);
    expect(state.fields.name).toBe("Olena");

    vi.advanceTimersByTime(5000);
    expect(state.serverError).toBeNull();
  });

  it("shows the generic message for a response that isn't the API's", async () => {
    fillIn();
    fetchMock.mockResolvedValueOnce(
      new Response("<html>Fatal error</html>", { status: 500 }),
    );
    await submit();
    expect(state.serverError).toBe(MESSAGES.errorText);
  });

  it("shows the generic message when the network fails", async () => {
    fillIn();
    fetchMock.mockRejectedValueOnce(new TypeError("Failed to fetch"));
    await submit();
    expect(state.serverError).toBe(MESSAGES.errorText);
  });

  it("doesn't let an earlier error's timer hide a later one early", async () => {
    vi.useFakeTimers();
    fillIn();
    fetchMock.mockResolvedValue(json({ message: "First." }, 500));
    await submit();
    vi.advanceTimersByTime(4000);

    fetchMock.mockResolvedValue(json({ message: "Second." }, 500));
    await submit();
    vi.advanceTimersByTime(1500);
    expect(state.serverError).toBe("Second.");

    vi.advanceTimersByTime(3500);
    expect(state.serverError).toBeNull();
  });
});

describe("dismissPopup", () => {
  it("closes the success popup", () => {
    state.showSuccess = true;
    contactActions.dismissPopup();
    expect(state.showSuccess).toBe(false);
  });
});

describe("initPhone", () => {
  afterEach(() => {
    delete window.intlTelInput;
  });

  it("puts the widget on the phone input, which submit then checks", async () => {
    window.intlTelInput = vi.fn(() => phoneWidget(false));
    fake.ref = inputs.phone;
    inputs.phone.addEventListener = vi.fn();
    contactCallbacks.initPhone();
    expect(window.intlTelInput).toHaveBeenCalledWith(
      inputs.phone,
      expect.objectContaining({ excludeCountries: ["ru", "kz"] }),
    );

    fillIn();
    type("phone", "123");
    await submit();
    expect(state.errors.phone).toBe(MESSAGES.invalidPhone);
  });

  it("does nothing without the intlTelInput script", () => {
    fake.ref = inputs.phone;
    expect(() => contactCallbacks.initPhone()).not.toThrow();
  });
});
