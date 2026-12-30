# Remove the loyalty enrollment page and fold the social account detail route

`LoyaltyEnrollment` (`/loyalty/enroll`) had no inbound link in the menu, actions or
code, so its page, component, registry entry and test are removed. The `loyaltyAccount`
register data and the API are unchanged.

`SocialAccountDetail` was the same view as `SocialAccounts` on a second route, there
only so the account being connected is in the path (OpenRegister keeps only the path
of a return URL). `SocialAccounts` now takes an optional `:id` (`/social-accounts/:id?`),
and the row action opens it.

Story: ConductionNL/pipelinq#6507.
