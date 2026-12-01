import React from 'react';
import { useApp } from '../../context/AppContext';

const LAST_UPDATED = '1 December 2026';

const sections = [
  { id: 'introduction', title: '1. Introduction' },
  { id: 'information-we-collect', title: '2. Information We Collect' },
  { id: 'how-we-use-information', title: '3. How We Use Information' },
  { id: 'authentication-security', title: '4. Authentication and Account Security' },
  { id: 'cookies', title: '5. Cookies and Similar Technologies' },
  { id: 'sharing', title: '6. How We Share Information' },
  { id: 'storage-retention', title: '7. Data Storage and Retention' },
  { id: 'security', title: '8. Data Security' },
  { id: 'rights-choices', title: '9. User Rights and Choices' },
  { id: 'third-party', title: '10. Third-Party Services and External Links' },
  { id: 'international-transfers', title: '11. International Data Transfers' },
  { id: 'children', title: '12. Children\'s Privacy' },
  { id: 'changes', title: '13. Changes to This Privacy Policy' },
  { id: 'contact', title: '14. Contact and Privacy Requests' },
];

export const PrivacyPolicyPage: React.FC = () => {
  const { setCurrentView, currentTheme } = useApp();

  return (
    <main className="min-h-[70vh] px-4 py-16 sm:px-6 lg:px-8 bg-[#07141E]">
      <div className="mx-auto max-w-6xl">
        <div className="max-w-3xl">
          <p className="text-xs font-semibold uppercase tracking-[0.2em] text-[#E7C878]">Legal</p>
          <h1 className="mt-3 font-serif-luxury text-3xl font-bold text-white sm:text-4xl">Privacy Policy</h1>
          <p className="mt-4 text-sm leading-7 text-slate-300">
            This Privacy Policy explains how {currentTheme.agencyName || 'TaisarTownHub'} handles information when you visit
            the website, create an account, submit inquiries, manage agency listings, or use related platform features.
          </p>
          <p className="mt-3 text-sm text-slate-400">
            <strong className="text-slate-300">Last Updated:</strong> {LAST_UPDATED}
          </p>
        </div>

        <div className="mt-10 grid gap-8 lg:grid-cols-[280px_minmax(0,1fr)]">
          <aside className="lg:sticky lg:top-24 lg:self-start">
            <nav aria-label="Privacy Policy table of contents" className="rounded-2xl border border-slate-800 bg-[#0B1220] p-5">
              <h2 className="text-sm font-semibold uppercase tracking-wider text-white">Table of Contents</h2>
              <ul className="mt-4 space-y-2 text-sm">
                {sections.map((section) => (
                  <li key={section.id}>
                    <a href={`#${section.id}`} className="text-slate-300 hover:text-[#E7C878] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#E7C878] rounded">
                      {section.title}
                    </a>
                  </li>
                ))}
              </ul>
            </nav>
          </aside>

          <article className="space-y-10 text-sm leading-7 text-slate-300">
            <section id="introduction" className="scroll-mt-24 rounded-2xl border border-slate-800 bg-[#0B1220] p-6 sm:p-8">
              <h2 className="text-xl font-semibold text-white">1. Introduction</h2>
              <p className="mt-4">
                {currentTheme.agencyName || 'TaisarTownHub'} is an online property marketplace focused on Taiser Town
                (MDA Scheme 45), Karachi. The platform allows visitors to browse public property and agency information,
                submit inquiries, and allows authorized users/agencies to manage listings and related business workflows.
              </p>
              <p className="mt-3">
                This policy applies to visitors, registered users, agency members, and anyone who interacts with the
                public website or authenticated platform features. It covers information handled through the website,
                related forms, account features, and platform services currently implemented in the application.
              </p>
              <p className="mt-3">
                The operator/business identity details displayed on this website are limited to verified contact and
                business information available in the application. Where a legal entity name, registered address, or
                other legal detail is not verified in repository/configured business records, it is not stated here.
              </p>
            </section>

            <section id="information-we-collect" className="scroll-mt-24 rounded-2xl border border-slate-800 bg-[#0B1220] p-6 sm:p-8">
              <h2 className="text-xl font-semibold text-white">2. Information We Collect</h2>
              <p className="mt-4">We collect information that you provide directly and some information that is generated or processed automatically when you use the platform.</p>

              <h3 className="mt-5 text-base font-semibold text-[#F6E3B4]">Information you provide</h3>
              <ul className="mt-2 list-disc space-y-2 pl-5">
                <li><strong className="text-slate-200">Account information:</strong> name, email address, password/authentication credentials (handled by the authentication system), phone number where provided, profile/avatar details, and account role/permissions.</li>
                <li><strong className="text-slate-200">Agency and business information:</strong> agency name, description, contact details, office/city information, registration/website details where provided, agency member records, roles, and verification/status information used by platform workflows.</li>
                <li><strong className="text-slate-200">Listings and marketplace information:</strong> property/listing details, descriptions, images/videos/documents attached to listings or media, pricing and property attributes, and agency/dealer-related listing information.</li>
                <li><strong className="text-slate-200">Inquiries and communications:</strong> name, phone, email, subject, preferred property/project, budget range, message content, and anti-spam/captcha response when you submit inquiry/contact forms.</li>
                <li><strong className="text-slate-200">Uploaded documents:</strong> documents uploaded to the private document/file vault features, including file metadata (such as name/type/size), content, and access/share records where those features are used.</li>
                <li><strong className="text-slate-200">Newsletter/subscription information:</strong> email address if you subscribe to newsletter updates.</li>
              </ul>

              <h3 className="mt-5 text-base font-semibold text-[#F6E3B4]">Information collected or generated automatically</h3>
              <ul className="mt-2 list-disc space-y-2 pl-5">
                <li><strong className="text-slate-200">Technical and usage data:</strong> standard server/request information such as IP address, browser/device information, timestamps, and logs may be processed by the application or hosting infrastructure for security, debugging, and reliability.</li>
                <li><strong className="text-slate-200">Authentication/session data:</strong> authentication tokens, session identifiers, or similar technical data required to keep you signed in and protect accounts.</li>
                <li><strong className="text-slate-200">Local browser storage:</strong> the frontend stores some functional data in browser storage (for example session token, theme/preferences, compare/favorites/demo-related UI state where applicable).</li>
              </ul>
            </section>

            <section id="how-we-use-information" className="scroll-mt-24 rounded-2xl border border-slate-800 bg-[#0B1220] p-6 sm:p-8">
              <h2 className="text-xl font-semibold text-white">3. How We Use Information</h2>
              <ul className="mt-4 list-disc space-y-2 pl-5">
                <li>Create, manage, and authenticate user and agency accounts.</li>
                <li>Provide marketplace features, including public listings, agency profiles, and inquiries.</li>
                <li>Process and respond to contact forms, inquiries, and support requests.</li>
                <li>Manage agency memberships, roles, permissions, and administrative workflows.</li>
                <li>Store, manage, and control access to uploaded files and private documents where those features are used.</li>
                <li>Protect the platform against fraud, abuse, unauthorized access, and security incidents.</li>
                <li>Maintain service reliability, troubleshoot issues, and improve platform functionality.</li>
                <li>Send service-related communications such as account, security, verification, or inquiry-related messages where configured.</li>
                <li>Comply with applicable legal obligations or lawful requests where required.</li>
              </ul>
              <p className="mt-4">We do not describe uses that are not supported by the current application implementation. TaisarTownHub does not claim to sell personal information.</p>
            </section>

            <section id="authentication-security" className="scroll-mt-24 rounded-2xl border border-slate-800 bg-[#0B1220] p-6 sm:p-8">
              <h2 className="text-xl font-semibold text-white">4. Authentication and Account Security</h2>
              <p className="mt-4">
                The current application codebase uses Laravel-based authentication with Sanctum token support for API/authenticated requests. Optional Google OAuth configuration exists in environment/configuration; it is used only when configured. Clerk integration code exists in the repository as an optional/additive foundation, but it is disabled by default and should not be described as active unless configured/enabled in the deployed environment.
              </p>
              <p className="mt-3">
                Authentication data may include account identifiers, hashed passwords (where password auth is used), email verification state, multi-factor authentication settings, recovery/security metadata, and session/token information needed to authenticate requests. We do not expose passwords, password hashes, raw tokens, or internal security secrets in the UI.
              </p>
            </section>

            <section id="cookies" className="scroll-mt-24 rounded-2xl border border-slate-800 bg-[#0B1220] p-6 sm:p-8">
              <h2 className="text-xl font-semibold text-white">5. Cookies and Similar Technologies</h2>
              <p className="mt-4">
                The application may use essential cookies/session mechanisms and browser storage for authentication, security, and functional behavior. The frontend also uses browser storage (such as localStorage/sessionStorage) for functional state including session token handling, UI preferences, compare/favorites, and demo/presentation-related state where applicable.
              </p>
              <p className="mt-3">
                We did not verify active third-party advertising cookies or analytics trackers in the frontend source during this review. If analytics/tracking services are added later, this policy should be updated before or when they become active.
              </p>
              <p className="mt-3">
                You can control cookies through your browser settings. Disabling essential cookies or storage may affect sign-in, security, or site functionality.
              </p>
            </section>

            <section id="sharing" className="scroll-mt-24 rounded-2xl border border-slate-800 bg-[#0B1220] p-6 sm:p-8">
              <h2 className="text-xl font-semibold text-white">6. How We Share Information</h2>
              <ul className="mt-4 list-disc space-y-2 pl-5">
                <li><strong className="text-slate-200">Public marketplace visibility:</strong> listing information, agency profile information, and other content intentionally published as public may be visible to visitors.</li>
                <li><strong className="text-slate-200">Service providers/infrastructure:</strong> hosting, email, storage, and security providers may process data on behalf of the platform when configured and necessary to operate the service.</li>
                <li><strong className="text-slate-200">Authentication providers:</strong> if optional external auth (such as Google OAuth) is configured, relevant identity data is exchanged with that provider.</li>
                <li><strong className="text-slate-200">Legal/safety reasons:</strong> information may be disclosed if required by law, legal process, or to protect rights, safety, and platform security.</li>
              </ul>
              <p className="mt-4">
                Private account data, private agency documents, and document-vault files are not intended to be publicly accessible. Access is controlled by application authorization/role rules where implemented.
              </p>
            </section>

            <section id="storage-retention" className="scroll-mt-24 rounded-2xl border border-slate-800 bg-[#0B1220] p-6 sm:p-8">
              <h2 className="text-xl font-semibold text-white">7. Data Storage and Retention</h2>
              <p className="mt-4">
                Information is stored in application databases and configured file/storage systems used by the deployment (for example private/local storage; S3-compatible storage may be configured depending on environment). Some records may also exist in backups, logs, or audit/security records maintained by the platform or infrastructure providers.
              </p>
              <p className="mt-3">
                No single fixed retention period is hard-coded as a universal policy across all data types in the reviewed codebase. Retention may depend on account status, operational needs, security/audit requirements, legal obligations, and backup/log cycles. This is an owner-confirmation item before production publication.
              </p>
              <p className="mt-3">
                If an account deletion request is supported, some information may still need to be retained for legitimate operational, security, fraud-prevention, or legal reasons, and residual copies may persist in backups for a limited period.
              </p>
            </section>

            <section id="security" className="scroll-mt-24 rounded-2xl border border-slate-800 bg-[#0B1220] p-6 sm:p-8">
              <h2 className="text-xl font-semibold text-white">8. Data Security</h2>
              <p className="mt-4">
                The application includes security controls such as authentication, role/permission checks, agency/tenant-aware access patterns, private document handling, and validation/rate-limiting in various API flows. Environment/configuration also includes malware-scanning settings (ClamAV) and secure deployment controls; their effectiveness depends on correct deployment and operational configuration.
              </p>
              <p className="mt-3">
                While we take reasonable technical and organizational measures, no website, application, storage system, or transmission method can be guaranteed to be completely secure. You should also protect your account credentials and use strong, unique passwords.
              </p>
            </section>

            <section id="rights-choices" className="scroll-mt-24 rounded-2xl border border-slate-800 bg-[#0B1220] p-6 sm:p-8">
              <h2 className="text-xl font-semibold text-white">9. User Rights and Choices</h2>
              <p className="mt-4">Depending on your account and applicable law, you may request to:</p>
              <ul className="mt-2 list-disc space-y-2 pl-5">
                <li>Access personal information associated with your account.</li>
                <li>Correct inaccurate or incomplete information.</li>
                <li>Update account/profile details through available account features.</li>
                <li>Request deletion of your account or personal information, subject to legitimate retention requirements.</li>
                <li>Ask questions about how your information is processed.</li>
              </ul>
              <p className="mt-3">
                Some requests may require identity verification and may be handled manually by support/admin staff if a self-service feature is not available. We do not promise a fully self-service privacy request workflow unless explicitly implemented.
              </p>
            </section>

            <section id="third-party" className="scroll-mt-24 rounded-2xl border border-slate-800 bg-[#0B1220] p-6 sm:p-8">
              <h2 className="text-xl font-semibold text-white">10. Third-Party Services and External Links</h2>
              <p className="mt-4">
                The platform may interact with third-party services depending on configuration, such as email providers, hosting/infrastructure providers, optional Google OAuth, optional S3-compatible storage, and malware scanning services (e.g., ClamAV). Only configured/active services process data in a given deployment.
              </p>
              <p className="mt-3">
                The website may contain links to external sites or social platforms. Those third parties have their own privacy practices and policies, which we do not control.
              </p>
            </section>

            <section id="international-transfers" className="scroll-mt-24 rounded-2xl border border-slate-800 bg-[#0B1220] p-6 sm:p-8">
              <h2 className="text-xl font-semibold text-white">11. International Data Transfers</h2>
              <p className="mt-4">
                Depending on the hosting/infrastructure and third-party providers configured for a deployment, information may be processed in Pakistan or in other countries. The exact hosting region/provider locations were not fully verifiable from repository code alone and should be confirmed by the deployment owner before production publication.
              </p>
            </section>

            <section id="children" className="scroll-mt-24 rounded-2xl border border-slate-800 bg-[#0B1220] p-6 sm:p-8">
              <h2 className="text-xl font-semibold text-white">12. Children's Privacy</h2>
              <p className="mt-4">
                TaisarTownHub is intended for general property marketplace use by individuals and businesses. We do not knowingly design the platform for children. If you believe a child has provided personal information inappropriately, contact us using the details below so we can review the request.
              </p>
            </section>

            <section id="changes" className="scroll-mt-24 rounded-2xl border border-slate-800 bg-[#0B1220] p-6 sm:p-8">
              <h2 className="text-xl font-semibold text-white">13. Changes to This Privacy Policy</h2>
              <p className="mt-4">
                We may update this Privacy Policy from time to time to reflect changes in the platform, legal requirements, or operational practices. Updates will be posted on this page with a revised "Last Updated" date. We do not claim email notification of policy changes unless such functionality is actually implemented.
              </p>
            </section>

            <section id="contact" className="scroll-mt-24 rounded-2xl border border-slate-800 bg-[#0B1220] p-6 sm:p-8">
              <h2 className="text-xl font-semibold text-white">14. Contact and Privacy Requests</h2>
              <p className="mt-4">
                For privacy questions or requests, use the verified contact channels published by TaisarTownHub:
              </p>
              <ul className="mt-3 list-disc space-y-2 pl-5">
                <li>Email: <a className="text-[#E7C878] underline" href="mailto:contact@taisartownhub.com">contact@taisartownhub.com</a></li>
                <li>Phone: <a className="text-[#E7C878] underline" href="tel:+923218292831">+92 321 8292831</a></li>
                <li>Office: Executive Tower 4B, Main Northern Bypass Road, Scheme 45 Entrance, Karachi, Sindh, Pakistan</li>
              </ul>
              <div className="mt-5 flex flex-wrap gap-3">
                <button type="button" onClick={() => setCurrentView('contact')} className="rounded-lg bg-[#E7C878] px-4 py-2 text-xs font-semibold text-[#0B1220] hover:bg-[#F3C464]">Contact Us</button>
                <button type="button" onClick={() => setCurrentView('terms')} className="rounded-lg border border-slate-700 px-4 py-2 text-xs font-semibold text-slate-200 hover:border-[#E7C878]/50 hover:text-[#E7C878]">Terms of Service</button>
              </div>
            </section>
          </article>
        </div>
      </div>
    </main>
  );
};
