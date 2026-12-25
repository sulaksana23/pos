use laravel::broadcast::Channels;
use laravel::prelude::*;

use crate::models::User;

/// The kitchen board listens on a private channel; only signed-in active users may subscribe.
pub fn routes(channel: &mut Channels) {
    channel.private("kitchen", kitchen);
}

async fn kitchen(user: Authenticated<User>) -> bool {
    user.active
}
